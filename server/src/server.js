require('dotenv').config();
const http = require('http');
const app = require('./app');
const { setupWebSocket } = require('./websocket');
const { pool } = require('./db');
const fs = require('fs');
const path = require('path');

const PORT = process.env.PORT || 3001;

async function runMigrations() {
  const client = await pool.connect();
  try {
    console.log('[DB] Running migrations...');
    const schemaSQL = fs.readFileSync(path.join(__dirname, 'db/schema.sql'), 'utf8');
    await client.query(schemaSQL);
    console.log('[DB] Schema ready.');
    await seedDefaultData(client);
  } catch (err) {
    console.error('[DB] Migration error:', err.message);
    throw err;
  } finally {
    client.release();
  }
}

async function seedDefaultData(client) {
  // Insert default roles
  await client.query(`
    INSERT INTO roles (name, description) VALUES
      ('customer', 'End customer shipping goods'),
      ('customs_agent', 'Customs clearance specialist'),
      ('driver', 'Delivery driver'),
      ('warehouse_manager', 'Warehouse operations manager'),
      ('employee', 'Internal Portak employee'),
      ('admin', 'System administrator')
    ON CONFLICT (name) DO NOTHING
  `);

  // Check if we already have an admin
  const adminCheck = await client.query("SELECT id FROM users WHERE phone = '+249000000001'");
  if (adminCheck.rows.length > 0) {
    console.log('[DB] Seed data already exists, skipping.');
    return;
  }

  const bcrypt = require('bcryptjs');
  const { generateTrackingNumber } = require('./utils/helpers');

  const adminHash = await bcrypt.hash('Admin@1234', 10);
  const agentHash = await bcrypt.hash('Agent@1234', 10);
  const driverHash = await bcrypt.hash('Driver@1234', 10);
  const customerHash = await bcrypt.hash('Customer@123', 10);

  const adminRoleId = (await client.query("SELECT id FROM roles WHERE name='admin'")).rows[0].id;
  const agentRoleId = (await client.query("SELECT id FROM roles WHERE name='customs_agent'")).rows[0].id;
  const driverRoleId = (await client.query("SELECT id FROM roles WHERE name='driver'")).rows[0].id;
  const customerRoleId = (await client.query("SELECT id FROM roles WHERE name='customer'")).rows[0].id;
  const employeeRoleId = (await client.query("SELECT id FROM roles WHERE name='employee'")).rows[0].id;

  // Admin user
  const adminUser = (await client.query(
    `INSERT INTO users (name, phone, email, password_hash, role_id) VALUES ('Admin User', '+249000000001', 'admin@portak.com', $1, $2) RETURNING id`,
    [adminHash, adminRoleId]
  )).rows[0];

  // Customs agent user
  const agentUser = (await client.query(
    `INSERT INTO users (name, phone, email, password_hash, role_id) VALUES ('Ahmed Hassan', '+249000000002', 'ahmed@portak.com', $1, $2) RETURNING id`,
    [agentHash, agentRoleId]
  )).rows[0];

  // Driver user
  const driverUser = (await client.query(
    `INSERT INTO users (name, phone, email, password_hash, role_id) VALUES ('Osman Mahjoub', '+249000000003', 'osman@portak.com', $1, $2) RETURNING id`,
    [driverHash, driverRoleId]
  )).rows[0];

  // Customer user
  const customerUser = (await client.query(
    `INSERT INTO users (name, phone, email, password_hash, role_id) VALUES ('Mohammed Ali', '+249000000004', 'mohammed@example.com', $1, $2) RETURNING id`,
    [customerHash, customerRoleId]
  )).rows[0];

  // Employee user
  const employeeUser = (await client.query(
    `INSERT INTO users (name, phone, email, password_hash, role_id) VALUES ('Sara Ahmed', '+249000000005', 'sara@portak.com', $1, $2) RETURNING id`,
    [adminHash, employeeRoleId]
  )).rows[0];

  // Warehouse
  const warehouse = (await client.query(
    `INSERT INTO warehouses (name, location, address, capacity, used_capacity, manager_id)
     VALUES ('Port Sudan Warehouse A', 'Port Sudan', 'Yard 4B, Port Sudan Industrial Zone', 1000, 340, $1) RETURNING id`,
    [adminUser.id]
  )).rows[0];

  // Customs agent profile
  const agentProfile = (await client.query(
    `INSERT INTO customs_agents (user_id, officer_id, department, assigned_region, warehouse_id)
     VALUES ($1, '#C-104', 'Port Sudan Customs Authority', 'Port Sudan', $2) RETURNING id`,
    [agentUser.id, warehouse.id]
  )).rows[0];

  // Driver profile
  const driverProfile = (await client.query(
    `INSERT INTO drivers (user_id, license_number, license_expiry, vehicle_type, vehicle_number, vehicle_capacity, rating, total_trips)
     VALUES ($1, 'LIC-2024-001', '2026-12-31', 'truck', 'SD-2024-001', '25 tons', 4.8, 156) RETURNING id`,
    [driverUser.id]
  )).rows[0];

  // Employee profile
  await client.query(
    `INSERT INTO employees (user_id, employee_id, department, position, hire_date) VALUES ($1, 'EMP-001', 'Operations', 'Operations Manager', '2023-01-15')`,
    [employeeUser.id]
  );

  // Wallets
  for (const userId of [adminUser.id, agentUser.id, driverUser.id, customerUser.id, employeeUser.id]) {
    await client.query(`INSERT INTO wallets (user_id, balance) VALUES ($1, $2)`, [userId, userId === customerUser.id ? 25000 : 0]);
  }

  // Sample shipments
  const shipmentData = [
    { name: 'Electronics Batch #492', category: 'Electronics', status: 'in_clearance', cost: 5000, weight: 2.4, destination: 'Khartoum' },
    { name: 'Construction Materials', category: 'Construction Materials', status: 'in_transit', cost: 8000, weight: 15.0, destination: 'Omdurman' },
    { name: 'Textile Goods #77', category: 'Textiles', status: 'delivered', cost: 3500, weight: 8.2, destination: 'Khartoum' },
    { name: 'Machinery Parts', category: 'Machinery', status: 'customs_hold', cost: 12000, weight: 45.0, destination: 'Omdurman' },
    { name: 'Food Products', category: 'Food & Beverages', status: 'pending', cost: 2500, weight: 10.0, destination: 'Khartoum' },
  ];

  for (const s of shipmentData) {
    const tracking = generateTrackingNumber();
    const shipment = (await client.query(
      `INSERT INTO shipments (tracking_number, user_id, name, category, weight, source_port, destination, status, cost, customs_agent_id, warehouse_id, driver_id)
       VALUES ($1,$2,$3,$4,$5,'Port Sudan',$6,$7,$8,$9,$10,$11) RETURNING id`,
      [tracking, customerUser.id, s.name, s.category, s.weight, s.destination, s.status, s.cost, agentProfile.id, warehouse.id, s.status === 'in_transit' ? driverProfile.id : null]
    )).rows[0];

    await client.query(
      `INSERT INTO shipment_status_history (shipment_id, status, location, notes, changed_by) VALUES ($1,$2,'Port Sudan','Shipment created',$3)`,
      [shipment.id, 'pending', adminUser.id]
    );

    if (s.status !== 'pending') {
      await client.query(
        `INSERT INTO shipment_status_history (shipment_id, status, location, notes, changed_by) VALUES ($1,$2,'Port Sudan Customs','Under customs review',$3)`,
        [shipment.id, s.status, agentUser.id]
      );
    }
  }

  // Sample notifications
  await client.query(`
    INSERT INTO notifications (user_id, title, message, type) VALUES
      ($1, 'Welcome to Portak', 'Your account is active. Start shipping today!', 'info'),
      ($1, 'Shipment Update', 'Electronics Batch #492 is now in customs clearance.', 'shipment')
  `, [customerUser.id]);

  // Sample transaction
  const wallet = (await client.query('SELECT id FROM wallets WHERE user_id = $1', [customerUser.id])).rows[0];
  await client.query(
    `INSERT INTO transactions (wallet_id, type, amount, balance_after, description, reference) VALUES ($1,'deposit',25000,25000,'Initial wallet funding','DEP-INIT')`,
    [wallet.id]
  );

  console.log('[DB] Seed data inserted.');
  console.log('[CREDENTIALS] Admin: +249000000001 / Admin@1234');
  console.log('[CREDENTIALS] Agent: +249000000002 / Agent@1234');
  console.log('[CREDENTIALS] Driver: +249000000003 / Driver@1234');
  console.log('[CREDENTIALS] Customer: +249000000004 / OTP-based login');
}

async function start() {
  try {
    await runMigrations();
    const server = http.createServer(app);
    setupWebSocket(server);
    server.listen(PORT, '0.0.0.0', () => {
      console.log(`[Server] Portak API running on port ${PORT}`);
      console.log(`[Server] Environment: ${process.env.NODE_ENV || 'development'}`);
    });
  } catch (err) {
    console.error('[Server] Failed to start:', err.message);
    process.exit(1);
  }
}

start();
