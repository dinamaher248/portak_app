const express = require('express');
const router = express.Router();
const { body } = require('express-validator');
const { query, getClient } = require('../db');
const { authenticate } = require('../middleware/auth');
const { authorize, ROLES } = require('../middleware/rbac');
const { validate } = require('../middleware/validate');
const { paginationParams, buildPaginationResponse } = require('../utils/helpers');

// GET /api/wallet — get current user's wallet
router.get('/', authenticate, async (req, res) => {
  const result = await query(
    'SELECT * FROM wallets WHERE user_id = $1',
    [req.user.id]
  );
  if (!result.rows[0]) {
    const created = await query('INSERT INTO wallets (user_id) VALUES ($1) RETURNING *', [req.user.id]);
    return res.json({ success: true, data: created.rows[0] });
  }
  res.json({ success: true, data: result.rows[0] });
});

// GET /api/wallet/transactions
router.get('/transactions', authenticate, async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const walletRes = await query('SELECT id FROM wallets WHERE user_id = $1', [req.user.id]);
  if (!walletRes.rows[0]) return res.json({ success: true, data: [], pagination: { total: 0 } });
  
  const walletId = walletRes.rows[0].id;
  const count = await query('SELECT COUNT(*) FROM transactions WHERE wallet_id = $1', [walletId]);
  const result = await query(
    `SELECT t.*, s.tracking_number FROM transactions t
     LEFT JOIN shipments s ON t.shipment_id = s.id
     WHERE t.wallet_id = $1 ORDER BY t.created_at DESC LIMIT $2 OFFSET $3`,
    [walletId, limit, offset]
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

// POST /api/wallet/deposit
router.post('/deposit', authenticate, [
  body('amount').isFloat({ min: 1 }).withMessage('Amount must be positive'),
  body('description').optional().trim(),
], validate, async (req, res) => {
  const { amount, description } = req.body;
  const client = await getClient();
  try {
    await client.query('BEGIN');
    const walletRes = await client.query(
      'SELECT * FROM wallets WHERE user_id = $1 FOR UPDATE', [req.user.id]
    );
    let wallet = walletRes.rows[0];
    if (!wallet) {
      const created = await client.query('INSERT INTO wallets (user_id) VALUES ($1) RETURNING *', [req.user.id]);
      wallet = created.rows[0];
    }
    const newBalance = parseFloat(wallet.balance) + parseFloat(amount);
    await client.query('UPDATE wallets SET balance = $1, updated_at = NOW() WHERE id = $2', [newBalance, wallet.id]);
    const txResult = await client.query(
      `INSERT INTO transactions (wallet_id, type, amount, balance_after, description, reference)
       VALUES ($1, 'deposit', $2, $3, $4, $5) RETURNING *`,
      [wallet.id, amount, newBalance, description || 'Wallet deposit', `DEP-${Date.now()}`]
    );
    await client.query('COMMIT');
    res.json({ success: true, data: { transaction: txResult.rows[0], balance: newBalance } });
  } catch (err) {
    await client.query('ROLLBACK');
    throw err;
  } finally {
    client.release();
  }
});

// POST /api/wallet/pay-shipment
router.post('/pay-shipment', authenticate, [
  body('shipment_id').notEmpty(),
], validate, async (req, res) => {
  const { shipment_id } = req.body;
  const client = await getClient();
  try {
    await client.query('BEGIN');
    const [walletRes, shipmentRes] = await Promise.all([
      client.query('SELECT * FROM wallets WHERE user_id = $1 FOR UPDATE', [req.user.id]),
      client.query('SELECT * FROM shipments WHERE id = $1 AND user_id = $2', [shipment_id, req.user.id])
    ]);
    const wallet = walletRes.rows[0];
    const shipment = shipmentRes.rows[0];
    if (!wallet) throw Object.assign(new Error('Wallet not found'), { status: 404 });
    if (!shipment) throw Object.assign(new Error('Shipment not found'), { status: 404 });
    const totalCost = parseFloat(shipment.cost) + parseFloat(shipment.customs_fee || 0) + parseFloat(shipment.customs_tax || 0) + parseFloat(shipment.additional_fees || 0);
    if (parseFloat(wallet.balance) < totalCost) throw Object.assign(new Error('Insufficient balance'), { status: 400 });
    const newBalance = parseFloat(wallet.balance) - totalCost;
    await client.query('UPDATE wallets SET balance = $1, updated_at = NOW() WHERE id = $2', [newBalance, wallet.id]);
    const tx = await client.query(
      `INSERT INTO transactions (wallet_id, shipment_id, type, amount, balance_after, description, reference)
       VALUES ($1,$2,'payment',$3,$4,$5,$6) RETURNING *`,
      [wallet.id, shipment_id, totalCost, newBalance, `Payment for ${shipment.tracking_number}`, `PAY-${Date.now()}`]
    );
    await client.query('COMMIT');
    res.json({ success: true, data: { transaction: tx.rows[0], balance: newBalance } });
  } catch (err) {
    await client.query('ROLLBACK');
    if (err.status) return res.status(err.status).json({ success: false, message: err.message });
    throw err;
  } finally {
    client.release();
  }
});

// GET /api/wallet/all — admin only
router.get('/all', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const count = await query('SELECT COUNT(*) FROM wallets');
  const result = await query(
    `SELECT w.*, u.name as user_name, u.phone as user_phone
     FROM wallets w JOIN users u ON w.user_id = u.id
     ORDER BY w.balance DESC LIMIT $1 OFFSET $2`,
    [limit, offset]
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

module.exports = router;
