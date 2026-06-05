const express = require('express');
const router = express.Router();
const { body, query: qv } = require('express-validator');
const { query } = require('../db');
const { authenticate } = require('../middleware/auth');
const { authorize, ROLES } = require('../middleware/rbac');
const { validate } = require('../middleware/validate');
const { generateTrackingNumber, paginationParams, buildPaginationResponse } = require('../utils/helpers');

const SHIPMENT_SELECT = `
  SELECT s.*,
    u.name as customer_name, u.phone as customer_phone,
    d.id as driver_profile_id, du.name as driver_name,
    ca.officer_id as customs_officer_id, cu.name as customs_agent_name,
    w.name as warehouse_name
  FROM shipments s
  LEFT JOIN users u ON s.user_id = u.id
  LEFT JOIN drivers d ON s.driver_id = d.id
  LEFT JOIN users du ON d.user_id = du.id
  LEFT JOIN customs_agents ca ON s.customs_agent_id = ca.id
  LEFT JOIN users cu ON ca.user_id = cu.id
  LEFT JOIN warehouses w ON s.warehouse_id = w.id
`;

// GET /api/shipments — list (filtered by role)
router.get('/', authenticate, async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const { status, search } = req.query;

  let where = [];
  let params = [];
  let idx = 1;

  if (req.user.role === ROLES.CUSTOMER) {
    where.push(`s.user_id = $${idx++}`);
    params.push(req.user.id);
  } else if (req.user.role === ROLES.CUSTOMS_AGENT) {
    const agentRes = await query('SELECT id FROM customs_agents WHERE user_id = $1', [req.user.id]);
    if (agentRes.rows[0]) {
      where.push(`s.customs_agent_id = $${idx++}`);
      params.push(agentRes.rows[0].id);
    }
  } else if (req.user.role === ROLES.DRIVER) {
    const driverRes = await query('SELECT id FROM drivers WHERE user_id = $1', [req.user.id]);
    if (driverRes.rows[0]) {
      where.push(`s.driver_id = $${idx++}`);
      params.push(driverRes.rows[0].id);
    }
  }

  if (status) { where.push(`s.status = $${idx++}`); params.push(status); }
  if (search) {
    where.push(`(s.tracking_number ILIKE $${idx} OR s.name ILIKE $${idx} OR u.name ILIKE $${idx})`);
    params.push(`%${search}%`); idx++;
  }

  const whereClause = where.length ? 'WHERE ' + where.join(' AND ') : '';
  const countRes = await query(`SELECT COUNT(*) FROM shipments s LEFT JOIN users u ON s.user_id = u.id ${whereClause}`, params);
  const total = parseInt(countRes.rows[0].count);

  params.push(limit, offset);
  const result = await query(
    `${SHIPMENT_SELECT} ${whereClause} ORDER BY s.created_at DESC LIMIT $${idx++} OFFSET $${idx++}`,
    params
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, total, page, limit) });
});

// GET /api/shipments/:id
router.get('/:id', authenticate, async (req, res) => {
  const result = await query(`${SHIPMENT_SELECT} WHERE s.id = $1`, [req.params.id]);
  if (!result.rows[0]) return res.status(404).json({ success: false, message: 'Shipment not found' });

  const shipment = result.rows[0];
  if (req.user.role === ROLES.CUSTOMER && shipment.user_id !== req.user.id) {
    return res.status(403).json({ success: false, message: 'Access denied' });
  }

  // Fetch status history
  const history = await query(
    `SELECT h.*, u.name as changed_by_name FROM shipment_status_history h
     LEFT JOIN users u ON h.changed_by = u.id
     WHERE h.shipment_id = $1 ORDER BY h.created_at DESC`,
    [req.params.id]
  );

  // Fetch documents
  const docs = await query(
    'SELECT * FROM documents WHERE shipment_id = $1 ORDER BY created_at DESC',
    [req.params.id]
  );

  res.json({ success: true, data: { ...shipment, history: history.rows, documents: docs.rows } });
});

// POST /api/shipments
router.post('/', authenticate, authorize(ROLES.CUSTOMER, ROLES.ADMIN, ROLES.EMPLOYEE), [
  body('name').trim().notEmpty(),
  body('category').notEmpty(),
  body('weight').isFloat({ min: 0 }),
  body('source_port').notEmpty(),
  body('destination').notEmpty(),
], validate, async (req, res) => {
  const { name, category, description, weight, dimensions, quantity, source_port, destination, delivery_option, notes } = req.body;
  const tracking = generateTrackingNumber();
  const baseCost = parseFloat(weight) * 100 + (delivery_option === 'fast' ? 2000 : 500);

  const result = await query(
    `INSERT INTO shipments (tracking_number, user_id, name, category, description, weight, dimensions, quantity, source_port, destination, delivery_option, cost, notes)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13) RETURNING *`,
    [tracking, req.user.id, name, category, description||null, weight, dimensions||null, quantity||1, source_port, destination, delivery_option||'standard', baseCost, notes||null]
  );
  const shipment = result.rows[0];

  await query(
    'INSERT INTO shipment_status_history (shipment_id, status, notes, changed_by) VALUES ($1,$2,$3,$4)',
    [shipment.id, 'pending', 'Shipment created', req.user.id]
  );

  await query(
    `INSERT INTO notifications (user_id, title, message, type, data) VALUES ($1,$2,$3,$4,$5)`,
    [req.user.id, 'Shipment Created', `Your shipment ${tracking} has been created successfully.`, 'shipment', JSON.stringify({ shipmentId: shipment.id, tracking })]
  );

  res.status(201).json({ success: true, data: shipment });
});

// PATCH /api/shipments/:id/status
router.patch('/:id/status', authenticate, async (req, res) => {
  const { status, notes, location, hold_reason } = req.body;
  const allowed = ['pending','in_clearance','customs_hold','customs_released','in_warehouse','assigned_driver','in_transit','delivered','cancelled'];
  if (!allowed.includes(status)) return res.status(400).json({ success: false, message: 'Invalid status' });

  const existing = await query('SELECT * FROM shipments WHERE id = $1', [req.params.id]);
  if (!existing.rows[0]) return res.status(404).json({ success: false, message: 'Shipment not found' });

  await query(
    'UPDATE shipments SET status = $1, hold_reason = $2, updated_at = NOW() WHERE id = $3',
    [status, hold_reason || null, req.params.id]
  );
  await query(
    'INSERT INTO shipment_status_history (shipment_id, status, location, notes, changed_by) VALUES ($1,$2,$3,$4,$5)',
    [req.params.id, status, location||null, notes||null, req.user.id]
  );

  // Notify customer
  const shipment = existing.rows[0];
  await query(
    `INSERT INTO notifications (user_id, title, message, type, data) VALUES ($1,$2,$3,$4,$5)`,
    [shipment.user_id, 'Shipment Update', `Your shipment ${shipment.tracking_number} status changed to ${status}.`, 'shipment', JSON.stringify({ shipmentId: shipment.id })]
  );

  const updated = await query(`${SHIPMENT_SELECT} WHERE s.id = $1`, [req.params.id]);
  res.json({ success: true, data: updated.rows[0] });
});

// PATCH /api/shipments/:id/assign
router.patch('/:id/assign', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { driver_id, customs_agent_id, warehouse_id } = req.body;
  const updates = [];
  const params = [];
  let idx = 1;

  if (driver_id !== undefined) { updates.push(`driver_id = $${idx++}`); params.push(driver_id || null); }
  if (customs_agent_id !== undefined) { updates.push(`customs_agent_id = $${idx++}`); params.push(customs_agent_id || null); }
  if (warehouse_id !== undefined) { updates.push(`warehouse_id = $${idx++}`); params.push(warehouse_id || null); }
  if (!updates.length) return res.status(400).json({ success: false, message: 'Nothing to assign' });

  params.push(req.params.id);
  await query(`UPDATE shipments SET ${updates.join(', ')}, updated_at = NOW() WHERE id = $${idx}`, params);
  const updated = await query(`${SHIPMENT_SELECT} WHERE s.id = $1`, [req.params.id]);
  res.json({ success: true, data: updated.rows[0] });
});

// PATCH /api/shipments/:id/customs-costs
router.patch('/:id/customs-costs', authenticate, authorize(ROLES.CUSTOMS_AGENT, ROLES.ADMIN), async (req, res) => {
  const { customs_fee, customs_tax, additional_fees, customs_notes } = req.body;
  await query(
    'UPDATE shipments SET customs_fee=$1, customs_tax=$2, additional_fees=$3, customs_notes=$4, updated_at=NOW() WHERE id=$5',
    [customs_fee||0, customs_tax||0, additional_fees||0, customs_notes||null, req.params.id]
  );
  const updated = await query(`${SHIPMENT_SELECT} WHERE s.id = $1`, [req.params.id]);
  res.json({ success: true, data: updated.rows[0] });
});

// GET /api/shipments/:id/tracking
router.get('/:id/tracking', authenticate, async (req, res) => {
  const result = await query(
    `SELECT h.*, u.name as changed_by_name FROM shipment_status_history h
     LEFT JOIN users u ON h.changed_by = u.id
     WHERE h.shipment_id = $1 ORDER BY h.created_at ASC`,
    [req.params.id]
  );
  res.json({ success: true, data: result.rows });
});

module.exports = router;
