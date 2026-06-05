const express = require('express');
const router = express.Router();
const bcrypt = require('bcryptjs');
const { body } = require('express-validator');
const { query } = require('../db');
const { generateTokens, verifyRefreshToken } = require('../utils/jwt');
const { generateOTP, getOTPExpiry, isOTPValid } = require('../utils/otp');
const { validate } = require('../middleware/validate');
const { authenticate } = require('../middleware/auth');
const { sanitizeUser } = require('../utils/helpers');

// POST /api/auth/send-otp
router.post('/send-otp', [
  body('phone').trim().notEmpty().withMessage('Phone is required'),
], validate, async (req, res) => {
  const { phone } = req.body;
  const otp = generateOTP();
  const expiry = getOTPExpiry();

  // Check if user exists
  const existing = await query('SELECT id FROM users WHERE phone = $1', [phone]);
  
  if (existing.rows.length > 0) {
    await query('UPDATE users SET otp_code = $1, otp_expires_at = $2 WHERE phone = $3', [otp, expiry, phone]);
  } else {
    // Create placeholder user
    const roleRes = await query("SELECT id FROM roles WHERE name = 'customer' LIMIT 1");
    const roleId = roleRes.rows[0]?.id;
    await query(
      `INSERT INTO users (name, phone, role_id, otp_code, otp_expires_at)
       VALUES ($1, $2, $3, $4, $5)
       ON CONFLICT (phone) DO UPDATE SET otp_code = $4, otp_expires_at = $5`,
      ['New User', phone, roleId, otp, expiry]
    );
  }

  console.log(`[OTP] Phone: ${phone}, Code: ${otp}`); // In production, send via SMS
  res.json({ success: true, message: 'OTP sent successfully', debug_otp: process.env.NODE_ENV !== 'production' ? otp : undefined });
});

// POST /api/auth/verify-otp
router.post('/verify-otp', [
  body('phone').trim().notEmpty(),
  body('otp').trim().isLength({ min: 6, max: 6 }).withMessage('OTP must be 6 digits'),
], validate, async (req, res) => {
  const { phone, otp } = req.body;
  const result = await query(
    'SELECT u.*, r.name as role_name FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.phone = $1',
    [phone]
  );
  const user = result.rows[0];
  if (!user) return res.status(404).json({ success: false, message: 'User not found' });
  if (!isOTPValid(user.otp_code, user.otp_expires_at, otp)) {
    return res.status(400).json({ success: false, message: 'Invalid or expired OTP' });
  }

  const payload = { id: user.id, phone: user.phone, role: user.role_name, name: user.name };
  const { accessToken, refreshToken } = generateTokens(payload);

  await query(
    'UPDATE users SET otp_code = NULL, otp_expires_at = NULL, refresh_token = $1, last_login = NOW() WHERE id = $2',
    [refreshToken, user.id]
  );

  // Ensure wallet exists
  await query('INSERT INTO wallets (user_id) VALUES ($1) ON CONFLICT (user_id) DO NOTHING', [user.id]);

  res.json({ success: true, data: { user: sanitizeUser(user), accessToken, refreshToken } });
});

// POST /api/auth/register
router.post('/register', [
  body('name').trim().notEmpty().withMessage('Name is required'),
  body('phone').trim().notEmpty().withMessage('Phone is required'),
  body('email').optional().isEmail().withMessage('Invalid email'),
  body('password').optional().isLength({ min: 8 }),
], validate, async (req, res) => {
  const { name, phone, email, password } = req.body;
  const existing = await query('SELECT id FROM users WHERE phone = $1', [phone]);
  if (existing.rows.length > 0) {
    return res.status(409).json({ success: false, message: 'Phone already registered' });
  }

  const roleRes = await query("SELECT id FROM roles WHERE name = 'customer' LIMIT 1");
  const roleId = roleRes.rows[0]?.id;
  const passwordHash = password ? await bcrypt.hash(password, 10) : null;

  const result = await query(
    `INSERT INTO users (name, phone, email, password_hash, role_id)
     VALUES ($1, $2, $3, $4, $5) RETURNING *`,
    [name, phone, email || null, passwordHash, roleId]
  );
  const user = result.rows[0];

  // Create wallet
  await query('INSERT INTO wallets (user_id) VALUES ($1)', [user.id]);

  const payload = { id: user.id, phone: user.phone, role: 'customer', name: user.name };
  const { accessToken, refreshToken } = generateTokens(payload);
  await query('UPDATE users SET refresh_token = $1 WHERE id = $2', [refreshToken, user.id]);

  res.status(201).json({ success: true, data: { user: sanitizeUser(user), accessToken, refreshToken } });
});

// POST /api/auth/login (password-based for agents/admin)
router.post('/login', [
  body('phone').trim().notEmpty(),
  body('password').notEmpty(),
], validate, async (req, res) => {
  const { phone, password } = req.body;
  const result = await query(
    'SELECT u.*, r.name as role_name FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.phone = $1',
    [phone]
  );
  const user = result.rows[0];
  if (!user) return res.status(401).json({ success: false, message: 'Invalid credentials' });
  if (user.status !== 'active') return res.status(403).json({ success: false, message: 'Account suspended' });

  if (user.password_hash) {
    const valid = await bcrypt.compare(password, user.password_hash);
    if (!valid) return res.status(401).json({ success: false, message: 'Invalid credentials' });
  }

  const payload = { id: user.id, phone: user.phone, role: user.role_name, name: user.name };
  const { accessToken, refreshToken } = generateTokens(payload);
  await query('UPDATE users SET refresh_token = $1, last_login = NOW() WHERE id = $2', [refreshToken, user.id]);

  res.json({ success: true, data: { user: sanitizeUser(user), accessToken, refreshToken } });
});

// POST /api/auth/refresh
router.post('/refresh', async (req, res) => {
  const { refreshToken } = req.body;
  if (!refreshToken) return res.status(401).json({ success: false, message: 'Refresh token required' });
  try {
    const decoded = verifyRefreshToken(refreshToken);
    const result = await query(
      'SELECT u.*, r.name as role_name FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.id = $1 AND u.refresh_token = $2',
      [decoded.id, refreshToken]
    );
    const user = result.rows[0];
    if (!user) return res.status(401).json({ success: false, message: 'Invalid refresh token' });

    const payload = { id: user.id, phone: user.phone, role: user.role_name, name: user.name };
    const tokens = generateTokens(payload);
    await query('UPDATE users SET refresh_token = $1 WHERE id = $2', [tokens.refreshToken, user.id]);
    res.json({ success: true, data: tokens });
  } catch {
    res.status(401).json({ success: false, message: 'Invalid or expired refresh token' });
  }
});

// POST /api/auth/logout
router.post('/logout', authenticate, async (req, res) => {
  await query('UPDATE users SET refresh_token = NULL WHERE id = $1', [req.user.id]);
  res.json({ success: true, message: 'Logged out' });
});

// GET /api/auth/me
router.get('/me', authenticate, async (req, res) => {
  const result = await query(
    'SELECT u.*, r.name as role_name FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.id = $1',
    [req.user.id]
  );
  if (!result.rows[0]) return res.status(404).json({ success: false, message: 'User not found' });
  res.json({ success: true, data: sanitizeUser(result.rows[0]) });
});

module.exports = router;
