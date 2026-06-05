const express = require('express');
const router = express.Router();
const bcrypt = require('bcryptjs');
const { body } = require('express-validator');
const { query } = require('../db');
const { authenticate } = require('../middleware/auth');
const { authorize, ROLES } = require('../middleware/rbac');
const { validate } = require('../middleware/validate');
const { sanitizeUser, paginationParams, buildPaginationResponse } = require('../utils/helpers');

// GET /api/users/profile
router.get('/profile', authenticate, async (req, res) => {
  const result = await query(
    'SELECT u.*, r.name as role_name FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.id = $1',
    [req.user.id]
  );
  if (!result.rows[0]) return res.status(404).json({ success: false, message: 'User not found' });
  res.json({ success: true, data: sanitizeUser(result.rows[0]) });
});

// PATCH /api/users/profile
router.patch('/profile', authenticate, [
  body('name').optional().trim().notEmpty(),
  body('email').optional().isEmail(),
], validate, async (req, res) => {
  const { name, email, avatar_url } = req.body;
  const updates = []; const params = []; let idx = 1;
  if (name) { updates.push(`name = $${idx++}`); params.push(name); }
  if (email !== undefined) { updates.push(`email = $${idx++}`); params.push(email); }
  if (avatar_url !== undefined) { updates.push(`avatar_url = $${idx++}`); params.push(avatar_url); }
  if (!updates.length) return res.status(400).json({ success: false, message: 'Nothing to update' });
  params.push(req.user.id);
  const result = await query(
    `UPDATE users SET ${updates.join(', ')}, updated_at = NOW() WHERE id = $${idx} RETURNING *`,
    params
  );
  res.json({ success: true, data: sanitizeUser(result.rows[0]) });
});

// GET /api/users — admin only
router.get('/', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const { role, status, search } = req.query;
  let where = []; let params = []; let idx = 1;
  if (role) { where.push(`r.name = $${idx++}`); params.push(role); }
  if (status) { where.push(`u.status = $${idx++}`); params.push(status); }
  if (search) { where.push(`(u.name ILIKE $${idx} OR u.phone ILIKE $${idx} OR u.email ILIKE $${idx})`); params.push(`%${search}%`); idx++; }
  const wc = where.length ? 'WHERE ' + where.join(' AND ') : '';
  const count = await query(`SELECT COUNT(*) FROM users u LEFT JOIN roles r ON u.role_id = r.id ${wc}`, params);
  params.push(limit, offset);
  const result = await query(
    `SELECT u.*, r.name as role_name FROM users u LEFT JOIN roles r ON u.role_id = r.id ${wc} ORDER BY u.created_at DESC LIMIT $${idx++} OFFSET $${idx++}`,
    params
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows.map(sanitizeUser), parseInt(count.rows[0].count), page, limit) });
});

// POST /api/users — admin creates user
router.post('/', authenticate, authorize(ROLES.ADMIN), [
  body('name').trim().notEmpty(),
  body('phone').trim().notEmpty(),
  body('role').notEmpty(),
  body('password').notEmpty().isLength({ min: 8 }),
], validate, async (req, res) => {
  const { name, phone, email, role, password, status } = req.body;
  const roleRes = await query('SELECT id FROM roles WHERE name = $1', [role]);
  if (!roleRes.rows[0]) return res.status(400).json({ success: false, message: 'Invalid role' });
  const passwordHash = await bcrypt.hash(password, 10);
  const result = await query(
    `INSERT INTO users (name, phone, email, password_hash, role_id, status) VALUES ($1,$2,$3,$4,$5,$6) RETURNING *`,
    [name, phone, email||null, passwordHash, roleRes.rows[0].id, status||'active']
  );
  const user = result.rows[0];
  await query('INSERT INTO wallets (user_id) VALUES ($1) ON CONFLICT DO NOTHING', [user.id]);
  res.status(201).json({ success: true, data: sanitizeUser(user) });
});

// PATCH /api/users/:id/status
router.patch('/:id/status', authenticate, authorize(ROLES.ADMIN), async (req, res) => {
  const { status } = req.body;
  if (!['active','inactive','suspended'].includes(status)) return res.status(400).json({ success: false, message: 'Invalid status' });
  const result = await query('UPDATE users SET status = $1, updated_at = NOW() WHERE id = $2 RETURNING *', [status, req.params.id]);
  if (!result.rows[0]) return res.status(404).json({ success: false, message: 'User not found' });
  res.json({ success: true, data: sanitizeUser(result.rows[0]) });
});

// GET /api/users/roles
router.get('/roles', authenticate, authorize(ROLES.ADMIN), async (req, res) => {
  const result = await query('SELECT * FROM roles ORDER BY name');
  res.json({ success: true, data: result.rows });
});

module.exports = router;
