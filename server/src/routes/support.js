const express = require('express');
const router = express.Router();
const { body } = require('express-validator');
const { query } = require('../db');
const { authenticate } = require('../middleware/auth');
const { authorize, ROLES } = require('../middleware/rbac');
const { validate } = require('../middleware/validate');
const { paginationParams, buildPaginationResponse } = require('../utils/helpers');

// GET /api/support/tickets
router.get('/tickets', authenticate, async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  let where = []; let params = []; let idx = 1;
  if (req.user.role === ROLES.CUSTOMER) {
    where.push(`t.user_id = $${idx++}`); params.push(req.user.id);
  }
  const wc = where.length ? 'WHERE ' + where.join(' AND ') : '';
  const count = await query(`SELECT COUNT(*) FROM support_tickets t ${wc}`, params);
  params.push(limit, offset);
  const result = await query(
    `SELECT t.*, u.name as user_name, a.name as assigned_name
     FROM support_tickets t LEFT JOIN users u ON t.user_id = u.id LEFT JOIN users a ON t.assigned_to = a.id
     ${wc} ORDER BY t.created_at DESC LIMIT $${idx++} OFFSET $${idx++}`,
    params
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

// POST /api/support/tickets
router.post('/tickets', authenticate, [
  body('subject').trim().notEmpty(),
  body('message').trim().notEmpty(),
], validate, async (req, res) => {
  const { subject, message, priority } = req.body;
  const result = await query(
    `INSERT INTO support_tickets (user_id, subject, message, priority) VALUES ($1,$2,$3,$4) RETURNING *`,
    [req.user.id, subject, message, priority || 'normal']
  );
  res.status(201).json({ success: true, data: result.rows[0] });
});

// PATCH /api/support/tickets/:id
router.patch('/tickets/:id', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), [
  body('status').optional().isIn(['open','in_progress','resolved','closed']),
], validate, async (req, res) => {
  const { status, resolution, assigned_to } = req.body;
  const result = await query(
    `UPDATE support_tickets SET status=COALESCE($1,status), resolution=COALESCE($2,resolution), assigned_to=COALESCE($3,assigned_to), updated_at=NOW() WHERE id=$4 RETURNING *`,
    [status, resolution, assigned_to, req.params.id]
  );
  if (!result.rows[0]) return res.status(404).json({ success: false, message: 'Ticket not found' });
  res.json({ success: true, data: result.rows[0] });
});

module.exports = router;
