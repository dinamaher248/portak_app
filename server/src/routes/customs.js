const express = require('express');
const router = express.Router();
const { body } = require('express-validator');
const { query } = require('../db');
const { authenticate } = require('../middleware/auth');
const { authorize, ROLES } = require('../middleware/rbac');
const { validate } = require('../middleware/validate');
const { paginationParams, buildPaginationResponse } = require('../utils/helpers');

const SHIPMENT_SELECT = `
  SELECT s.*,
    u.name as customer_name, u.phone as customer_phone,
    w.name as warehouse_name
  FROM shipments s
  LEFT JOIN users u ON s.user_id = u.id
  LEFT JOIN warehouses w ON s.warehouse_id = w.id
`;

// GET /api/customs/queue — agent's assigned shipments
router.get('/queue', authenticate, authorize(ROLES.CUSTOMS_AGENT, ROLES.ADMIN), async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const { status, search } = req.query;

  let where = [];
  let params = [];
  let idx = 1;

  if (req.user.role === ROLES.CUSTOMS_AGENT) {
    const agentRes = await query('SELECT id FROM customs_agents WHERE user_id = $1', [req.user.id]);
    if (!agentRes.rows[0]) return res.json({ success: true, data: [], pagination: { total: 0 } });
    where.push(`s.customs_agent_id = $${idx++}`);
    params.push(agentRes.rows[0].id);
  }

  if (status) { where.push(`s.status = $${idx++}`); params.push(status); }
  else { where.push(`s.status IN ('in_clearance','customs_hold','customs_released')`); }

  if (search) {
    where.push(`(s.tracking_number ILIKE $${idx} OR u.name ILIKE $${idx})`);
    params.push(`%${search}%`); idx++;
  }

  const wc = where.length ? 'WHERE ' + where.join(' AND ') : '';
  const count = await query(
    `SELECT COUNT(*) FROM shipments s LEFT JOIN users u ON s.user_id = u.id ${wc}`, params
  );
  params.push(limit, offset);
  const result = await query(
    `${SHIPMENT_SELECT} ${wc} ORDER BY s.created_at DESC LIMIT $${idx++} OFFSET $${idx++}`,
    params
  );

  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

// GET /api/customs/agent-profile
router.get('/agent-profile', authenticate, authorize(ROLES.CUSTOMS_AGENT), async (req, res) => {
  const result = await query(
    `SELECT ca.*, u.name, u.phone, u.email, u.avatar_url
     FROM customs_agents ca JOIN users u ON ca.user_id = u.id
     WHERE ca.user_id = $1`,
    [req.user.id]
  );
  if (!result.rows[0]) return res.status(404).json({ success: false, message: 'Agent profile not found' });
  res.json({ success: true, data: result.rows[0] });
});

// GET /api/customs/stats
router.get('/stats', authenticate, authorize(ROLES.CUSTOMS_AGENT, ROLES.ADMIN), async (req, res) => {
  let agentFilter = '';
  let params = [];

  if (req.user.role === ROLES.CUSTOMS_AGENT) {
    const agentRes = await query('SELECT id FROM customs_agents WHERE user_id = $1', [req.user.id]);
    if (agentRes.rows[0]) {
      agentFilter = `AND customs_agent_id = $1`;
      params = [agentRes.rows[0].id];
    }
  }

  const [pending, cleared, onHold, totalToday] = await Promise.all([
    query(`SELECT COUNT(*) FROM shipments WHERE status = 'in_clearance' ${agentFilter}`, params),
    query(`SELECT COUNT(*) FROM shipments WHERE status = 'customs_released' ${agentFilter}`, params),
    query(`SELECT COUNT(*) FROM shipments WHERE status = 'customs_hold' ${agentFilter}`, params),
    query(`SELECT COUNT(*) FROM shipments WHERE status = 'customs_released' AND DATE(updated_at) = CURRENT_DATE ${agentFilter}`, params),
  ]);

  res.json({
    success: true,
    data: {
      pending: parseInt(pending.rows[0].count),
      cleared: parseInt(cleared.rows[0].count),
      onHold: parseInt(onHold.rows[0].count),
      clearedToday: parseInt(totalToday.rows[0].count),
    },
  });
});

// POST /api/customs/:shipmentId/update-status
router.post('/:shipmentId/update-status', authenticate, authorize(ROLES.CUSTOMS_AGENT, ROLES.ADMIN), [
  body('status').notEmpty(),
  body('notes').optional().trim(),
], validate, async (req, res) => {
  const { status, notes, hold_reason, location } = req.body;
  const allowed = ['in_clearance', 'customs_hold', 'customs_released'];
  if (!allowed.includes(status)) return res.status(400).json({ success: false, message: 'Invalid customs status' });

  const existing = await query('SELECT * FROM shipments WHERE id = $1', [req.params.shipmentId]);
  if (!existing.rows[0]) return res.status(404).json({ success: false, message: 'Shipment not found' });

  await query(
    'UPDATE shipments SET status = $1, hold_reason = $2, customs_notes = $3, updated_at = NOW() WHERE id = $4',
    [status, hold_reason || null, notes || null, req.params.shipmentId]
  );
  await query(
    'INSERT INTO shipment_status_history (shipment_id, status, location, notes, changed_by) VALUES ($1,$2,$3,$4,$5)',
    [req.params.shipmentId, status, location || null, notes || null, req.user.id]
  );

  if (status === 'customs_released') {
    const agentRes = await query('SELECT id FROM customs_agents WHERE user_id = $1', [req.user.id]);
    if (agentRes.rows[0]) {
      await query('UPDATE customs_agents SET total_cleared = total_cleared + 1 WHERE id = $1', [agentRes.rows[0].id]);
    }
  }

  const shipment = existing.rows[0];
  await query(
    `INSERT INTO notifications (user_id, title, message, type, data) VALUES ($1,$2,$3,$4,$5)`,
    [shipment.user_id, 'Customs Update', `Your shipment ${shipment.tracking_number} customs status: ${status}.`, 'shipment', JSON.stringify({ shipmentId: shipment.id })]
  );

  const updated = await query(
    `SELECT s.*, u.name as customer_name FROM shipments s LEFT JOIN users u ON s.user_id = u.id WHERE s.id = $1`,
    [req.params.shipmentId]
  );
  res.json({ success: true, data: updated.rows[0] });
});

// POST /api/customs/:shipmentId/costs
router.post('/:shipmentId/costs', authenticate, authorize(ROLES.CUSTOMS_AGENT, ROLES.ADMIN), [
  body('customs_fee').isFloat({ min: 0 }),
  body('customs_tax').isFloat({ min: 0 }),
], validate, async (req, res) => {
  const { customs_fee, customs_tax, additional_fees, customs_notes } = req.body;
  await query(
    'UPDATE shipments SET customs_fee=$1, customs_tax=$2, additional_fees=$3, customs_notes=$4, updated_at=NOW() WHERE id=$5',
    [customs_fee, customs_tax, additional_fees || 0, customs_notes || null, req.params.shipmentId]
  );
  const updated = await query('SELECT * FROM shipments WHERE id = $1', [req.params.shipmentId]);
  res.json({ success: true, data: updated.rows[0] });
});

// GET /api/customs/agents — admin: list all agents
router.get('/agents', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const count = await query('SELECT COUNT(*) FROM customs_agents');
  const result = await query(
    `SELECT ca.*, u.name, u.phone, u.email, u.status, w.name as warehouse_name
     FROM customs_agents ca
     JOIN users u ON ca.user_id = u.id
     LEFT JOIN warehouses w ON ca.warehouse_id = w.id
     ORDER BY ca.created_at DESC LIMIT $1 OFFSET $2`,
    [limit, offset]
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

// POST /api/customs/agents — create agent profile
router.post('/agents', authenticate, authorize(ROLES.ADMIN), [
  body('user_id').notEmpty(),
  body('officer_id').notEmpty(),
  body('department').notEmpty(),
], validate, async (req, res) => {
  const { user_id, officer_id, department, assigned_region, warehouse_id } = req.body;
  const result = await query(
    `INSERT INTO customs_agents (user_id, officer_id, department, assigned_region, warehouse_id)
     VALUES ($1,$2,$3,$4,$5) RETURNING *`,
    [user_id, officer_id, department, assigned_region || null, warehouse_id || null]
  );
  res.status(201).json({ success: true, data: result.rows[0] });
});

module.exports = router;
