const fs = require('fs');
const path = require('path');
const { pool } = require('./index');

async function migrate() {
  const client = await pool.connect();
  try {
    console.log('Running database migrations...');
    const schemaSQL = fs.readFileSync(path.join(__dirname, 'schema.sql'), 'utf8');
    await client.query(schemaSQL);
    console.log('Schema migrations complete.');

    const seedSQL = fs.readFileSync(path.join(__dirname, 'seed.js'), 'utf8');
  } catch (err) {
    console.error('Migration error:', err.message);
    throw err;
  } finally {
    client.release();
  }
}

module.exports = { migrate };
