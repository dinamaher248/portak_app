const express = require('express');
const router = express.Router();
const { body } = require('express-validator');
const { query } = require('../db');
const { authenticate } = require('../middleware/auth');
const { authorize, ROLES } = require('../middleware/rbac');
const { validate } = require('../middleware/validate');
const { paginationParams, buildPaginationResponse, generateEmployeeId } = require('../utils/helpers');
const bcrypt = require('bcryptjs');

// ─── DASHBOARD OVERVIEW ─────────────────────────────────────────────────────

router.get('/dashboard', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const [
    totalShipments, pendingShipments, inTransit, delivered,
    totalUsers, activeDrivers, totalWalletBalance,
    recentShipments, shipmentsByStatus
  ] = await Promise.all([
    query("SELECT COUNT(*) FROM shipments"),
    query("SELECT COUNT(*) FROM shipments WHERE status = 'pending'"),
    query("SELECT COUNT(*) FROM shipments WHERE status = 'in_transit'"),
    query("SELECT COUNT(*) FROM shipments WHERE status = 'delivered'"),
    query("SELECT COUNT(*) FROM users WHERE status = 'active'"),
    query("SELECT COUNT(*) FROM drivers WHERE is_active = true AND is_available = true"),
    query("SELECT COALESCE(SUM(balance),0) as total FROM wallets"),
    query(`SELECT s.*, u.name as customer_name FROM shipments s LEFT JOIN users u ON s.user_id = u.id ORDER BY s.created_at DESC LIMIT 10`),
    query(`SELECT status, COUNT(*) as count FROM shipments GROUP BY status`),
  ]);

  const monthlyRevenue = await query(`
    SELECT DATE_TRUNC('month', created_at) as month, SUM(amount) as revenue
    FROM transactions WHERE type = 'payment' AND created_at >= NOW() - INTERVAL '6 months'
    GROUP BY month ORDER BY month
  `);

  res.json({
    success: true,
    data: {
      stats: {
        totalShipments: parseInt(totalShipments.rows[0].count),
        pendingShipments: parseInt(pendingShipments.rows[0].count),
        inTransit: parseInt(inTransit.rows[0].count),
        delivered: parseInt(delivered.rows[0].count),
        totalUsers: parseInt(totalUsers.rows[0].count),
        activeDrivers: parseInt(activeDrivers.rows[0].count),
        totalWalletBalance: parseFloat(totalWalletBalance.rows[0].total),
      },
      recentShipments: recentShipments.rows,
      shipmentsByStatus: shipmentsByStatus.rows,
      monthlyRevenue: monthlyRevenue.rows,
    },
  });
});

// ─── WAREHOUSES ──────────────────────────────────────────────────────────────

router.get('/warehouses', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE, ROLES.WAREHOUSE_MANAGER), async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const count = await query('SELECT COUNT(*) FROM warehouses');
  const result = await query(
    `SELECT w.*, u.name as manager_name FROM warehouses w LEFT JOIN users u ON w.manager_id = u.id ORDER BY w.name LIMIT $1 OFFSET $2`,
    [limit, offset]
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

router.post('/warehouses', authenticate, authorize(ROLES.ADMIN), [
  body('name').trim().notEmpty(),
  body('location').trim().notEmpty(),
  body('capacity').isInt({ min: 0 }),
], validate, async (req, res) => {
  const { name, location, address, capacity, manager_id, lat, lng } = req.body;
  const result = await query(
    `INSERT INTO warehouses (name, location, address, capacity, manager_id, lat, lng) VALUES ($1,$2,$3,$4,$5,$6,$7) RETURNING *`,
    [name, location, address||null, capacity, manager_id||null, lat||null, lng||null]
  );
  res.status(201).json({ success: true, data: result.rows[0] });
});

router.patch('/warehouses/:id', authenticate, authorize(ROLES.ADMIN), async (req, res) => {
  const { name, location, address, capacity, manager_id, is_active } = req.body;
  const result = await query(
    `UPDATE warehouses SET name=COALESCE($1,name), location=COALESCE($2,location), address=COALESCE($3,address),
     capacity=COALESCE($4,capacity), manager_id=COALESCE($5,manager_id), is_active=COALESCE($6,is_active), updated_at=NOW()
     WHERE id=$7 RETURNING *`,
    [name, location, address, capacity, manager_id, is_active, req.params.id]
  );
  if (!result.rows[0]) return res.status(404).json({ success: false, message: 'Warehouse not found' });
  res.json({ success: true, data: result.rows[0] });
});

// ─── DRIVERS ─────────────────────────────────────────────────────────────────

router.get('/drivers', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const { search, is_available } = req.query;
  let where = []; let params = []; let idx = 1;
  if (search) { where.push(`(u.name ILIKE $${idx} OR d.vehicle_number ILIKE $${idx})`); params.push(`%${search}%`); idx++; }
  if (is_available !== undefined) { where.push(`d.is_available = $${idx++}`); params.push(is_available === 'true'); }
  const wc = where.length ? 'WHERE ' + where.join(' AND ') : '';
  const count = await query(`SELECT COUNT(*) FROM drivers d JOIN users u ON d.user_id = u.id ${wc}`, params);
  params.push(limit, offset);
  const result = await query(
    `SELECT d.*, u.name, u.phone, u.email, u.status FROM drivers d JOIN users u ON d.user_id = u.id ${wc} ORDER BY d.created_at DESC LIMIT $${idx++} OFFSET $${idx++}`,
    params
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

router.post('/drivers', authenticate, authorize(ROLES.ADMIN), [
  body('user_id').notEmpty(),
  body('license_number').notEmpty(),
  body('vehicle_type').notEmpty(),
  body('vehicle_number').notEmpty(),
], validate, async (req, res) => {
  const { user_id, license_number, license_expiry, vehicle_type, vehicle_number, vehicle_capacity } = req.body;
  const result = await query(
    `INSERT INTO drivers (user_id, license_number, license_expiry, vehicle_type, vehicle_number, vehicle_capacity)
     VALUES ($1,$2,$3,$4,$5,$6) RETURNING *`,
    [user_id, license_number, license_expiry||null, vehicle_type, vehicle_number, vehicle_capacity||null]
  );
  res.status(201).json({ success: true, data: result.rows[0] });
});

router.patch('/drivers/:id/availability', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { is_available } = req.body;
  const result = await query('UPDATE drivers SET is_available=$1, updated_at=NOW() WHERE id=$2 RETURNING *', [is_available, req.params.id]);
  res.json({ success: true, data: result.rows[0] });
});

// ─── EMPLOYEES ────────────────────────────────────────────────────────────────

router.get('/employees', authenticate, authorize(ROLES.ADMIN), async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const count = await query('SELECT COUNT(*) FROM employees');
  const result = await query(
    `SELECT e.*, u.name, u.phone, u.email, u.status FROM employees e JOIN users u ON e.user_id = u.id ORDER BY e.created_at DESC LIMIT $1 OFFSET $2`,
    [limit, offset]
  );
  res.json({ success: true, ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit) });
});

router.post('/employees', authenticate, authorize(ROLES.ADMIN), [
  body('name').trim().notEmpty(),
  body('phone').trim().notEmpty(),
  body('department').notEmpty(),
  body('position').notEmpty(),
  body('password').notEmpty().isLength({ min: 8 }),
], validate, async (req, res) => {
  const { name, phone, email, department, position, hire_date, password } = req.body;
  const roleRes = await query("SELECT id FROM roles WHERE name = 'employee' LIMIT 1");
  const passwordHash = await bcrypt.hash(password, 10);
  const userResult = await query(
    `INSERT INTO users (name, phone, email, password_hash, role_id) VALUES ($1,$2,$3,$4,$5) RETURNING *`,
    [name, phone, email||null, passwordHash, roleRes.rows[0]?.id]
  );
  const empId = generateEmployeeId('EMP');
  const empResult = await query(
    `INSERT INTO employees (user_id, employee_id, department, position, hire_date) VALUES ($1,$2,$3,$4,$5) RETURNING *`,
    [userResult.rows[0].id, empId, department, position, hire_date||null]
  );
  res.status(201).json({ success: true, data: { ...empResult.rows[0], name, phone } });
});

// ─── REPORTS ─────────────────────────────────────────────────────────────────

router.get('/reports/shipments', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { from, to } = req.query;
  const fromDate = from || '2000-01-01';
  const toDate = to || new Date().toISOString();

  const [byStatus, byCategory, daily, topCustomers] = await Promise.all([
    query(`SELECT status, COUNT(*) as count FROM shipments WHERE created_at BETWEEN $1 AND $2 GROUP BY status`, [fromDate, toDate]),
    query(`SELECT category, COUNT(*) as count FROM shipments WHERE created_at BETWEEN $1 AND $2 GROUP BY category ORDER BY count DESC LIMIT 10`, [fromDate, toDate]),
    query(`SELECT DATE(created_at) as date, COUNT(*) as count FROM shipments WHERE created_at BETWEEN $1 AND $2 GROUP BY DATE(created_at) ORDER BY date DESC LIMIT 30`, [fromDate, toDate]),
    query(`SELECT u.name, u.phone, COUNT(s.id) as shipment_count, SUM(s.cost) as total_value
           FROM shipments s JOIN users u ON s.user_id = u.id WHERE s.created_at BETWEEN $1 AND $2
           GROUP BY u.id, u.name, u.phone ORDER BY shipment_count DESC LIMIT 10`, [fromDate, toDate]),
  ]);

  res.json({ success: true, data: { byStatus: byStatus.rows, byCategory: byCategory.rows, daily: daily.rows, topCustomers: topCustomers.rows } });
});

router.get('/reports/revenue', authenticate, authorize(ROLES.ADMIN, ROLES.EMPLOYEE), async (req, res) => {
  const { from, to } = req.query;
  const fromDate = from || '2000-01-01';
  const toDate = to || new Date().toISOString();

  const [total, byType, monthly] = await Promise.all([
    query(`SELECT COALESCE(SUM(amount),0) as total FROM transactions WHERE type='payment' AND created_at BETWEEN $1 AND $2`, [fromDate, toDate]),
    query(`SELECT type, COALESCE(SUM(amount),0) as total FROM transactions WHERE created_at BETWEEN $1 AND $2 GROUP BY type`, [fromDate, toDate]),
    query(`SELECT DATE_TRUNC('month', created_at) as month, COALESCE(SUM(amount),0) as revenue FROM transactions WHERE type='payment' AND created_at BETWEEN $1 AND $2 GROUP BY month ORDER BY month`, [fromDate, toDate]),
  ]);

  res.json({ success: true, data: { total: parseFloat(total.rows[0].total), byType: byType.rows, monthly: monthly.rows } });
});

module.exports = router;
