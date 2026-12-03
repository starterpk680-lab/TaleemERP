const express = require('express');
const path = require('path');
const fs = require('fs');
const mysql = require('mysql2/promise');

const app = express();
app.use(express.json({ limit: '10mb' }));

const PORT = Number(process.env.PORT || 3000);

let pool = null;
let dbMode = 'memory';

// In-memory fallback store if MySQL credentials are not yet configured
const memStore = {
  payments: [],
  applications: [],
  institutions: [
    {
      id: 1,
      name: 'Demo School',
      slug: 'demo-school',
      institution_type: 'school',
      owner_name: 'School Admin',
      email: 'school@example.com',
      phone: '0300-1234567',
      city: 'Lahore',
      status: 'active',
      subscription_status: 'trial',
      custom_fee_pkr: 5000,
      billing_cycle: 'monthly',
      branches_count: 2,
      ends_at: new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10),
    },
  ],
};

async function initDatabase() {
  const dbUrl = process.env.DATABASE_URL || process.env.MYSQL_URL;
  const host = process.env.DB_HOST || process.env.MYSQL_HOST || '127.0.0.1';
  const port = Number(process.env.DB_PORT || process.env.MYSQL_PORT || 3306);
  const user = process.env.DB_USERNAME || process.env.DB_USER || process.env.MYSQL_USER;
  const password = process.env.DB_PASSWORD ?? process.env.MYSQL_PASSWORD ?? '';
  const database = process.env.DB_DATABASE || process.env.DB_NAME || process.env.MYSQL_DATABASE || 'u740757898_taleemdb';

  if (!dbUrl && !user) {
    console.log('[DB] No MySQL credentials found in env; running in memory mode.');
    return;
  }

  try {
    pool = dbUrl
      ? mysql.createPool(dbUrl)
      : mysql.createPool({ host, port, user, password, database, waitForConnections: true, connectionLimit: 10 });

    await pool.query(`
      CREATE TABLE IF NOT EXISTS institutions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        slug VARCHAR(255) NOT NULL UNIQUE,
        institution_type VARCHAR(50) DEFAULT 'school',
        owner_name VARCHAR(255) DEFAULT '',
        email VARCHAR(255) DEFAULT '',
        phone VARCHAR(100) DEFAULT '',
        city VARCHAR(100) DEFAULT '',
        status VARCHAR(50) DEFAULT 'active',
        subscription_status VARCHAR(50) DEFAULT 'trial',
        custom_fee_pkr INT DEFAULT 5000,
        billing_cycle VARCHAR(20) DEFAULT 'monthly',
        branches_count INT DEFAULT 1,
        ends_at DATE NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      )
    `);

    await pool.query(`
      CREATE TABLE IF NOT EXISTS subscription_payments (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        institution_name VARCHAR(255) NOT NULL,
        institution_slug VARCHAR(255) NOT NULL,
        plan_name VARCHAR(100) DEFAULT 'Professional',
        billing_cycle VARCHAR(20) DEFAULT 'monthly',
        amount INT NOT NULL DEFAULT 5000,
        currency VARCHAR(10) DEFAULT 'PKR',
        payment_method VARCHAR(50) DEFAULT 'jazzcash',
        transaction_ref VARCHAR(255) NOT NULL,
        receipt_name VARCHAR(255) NULL,
        status VARCHAR(30) DEFAULT 'pending',
        rejection_reason TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      )
    `);

    await pool.query(`
      CREATE TABLE IF NOT EXISTS institution_applications (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        institution_name VARCHAR(255) NOT NULL,
        institution_type VARCHAR(50) DEFAULT 'school',
        slug VARCHAR(255) NOT NULL,
        owner_name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL,
        phone VARCHAR(100) DEFAULT '',
        city VARCHAR(100) DEFAULT '',
        estimated_students INT DEFAULT 0,
        custom_fee_pkr INT DEFAULT 5000,
        billing_cycle VARCHAR(20) DEFAULT 'monthly',
        notes TEXT NULL,
        status VARCHAR(30) DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      )
    `);

    const [rows] = await pool.query('SELECT COUNT(*) AS cnt FROM institutions');
    if (rows[0].cnt === 0) {
      const trialEnd = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10);
      await pool.query(
        `INSERT INTO institutions (name, slug, institution_type, owner_name, email, phone, city, status, subscription_status, custom_fee_pkr, billing_cycle, branches_count, ends_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
        ['Demo School', 'demo-school', 'school', 'School Admin', 'school@example.com', '0300-1234567', 'Lahore', 'active', 'trial', 5000, 'monthly', 2, trialEnd],
      );
    }

    dbMode = 'mysql';
    console.log(`[DB] Connected to MySQL (${database}) and verified tables.`);
  } catch (err) {
    console.error('[DB] MySQL connection failed, falling back to memory:', err.message);
    pool = null;
    dbMode = 'memory';
  }
}

app.get('/api/v1/health', (_req, res) => {
  res.json({ ok: true, database: dbMode });
});

app.get('/api/v1/public/branding', (_req, res) => {
  res.json({ platform_name: 'TaleemERP', tagline: 'School & Academy Management SaaS' });
});

app.post('/api/v1/auth/login', (req, res) => {
  const { email = '', password = '' } = req.body || {};
  const normalized = String(email).trim().toLowerCase();

  if (normalized === 'admin@trafiloop.org' && password === 'ChangeMe@123!') {
    return res.json({
      token: 'live-sa-' + Date.now(),
      user: { name: 'Super Admin', email: normalized, role: 'super_admin' },
      dashboard_path: '/admin',
    });
  }
  if (normalized === 'school@example.com' && password === 'School@123!') {
    return res.json({
      token: 'live-inst-' + Date.now(),
      user: { name: 'School Admin', email: normalized, role: 'institution_owner' },
      dashboard_path: '/app/demo-school',
    });
  }
  return res.status(401).json({ message: 'Invalid credentials.' });
});

app.post('/api/v1/auth/logout', (_req, res) => {
  res.json({ ok: true });
});

// Institution: list & submit subscription payments
app.get('/api/v1/app/:slug/subscription/payments', async (req, res) => {
  const { slug } = req.params;
  if (pool) {
    const [rows] = await pool.query(
      'SELECT * FROM subscription_payments WHERE institution_slug = ? ORDER BY id DESC',
      [slug],
    );
    return res.json({ data: rows });
  }
  return res.json({ data: memStore.payments.filter((p) => p.institution_slug === slug) });
});

app.post('/api/v1/app/:slug/subscription/payments', async (req, res) => {
  const { slug } = req.params;
  const {
    institution_name,
    plan_name = 'Professional',
    billing_cycle = 'monthly',
    amount = 5000,
    payment_method = 'jazzcash',
    transaction_ref,
    receipt_name = null,
  } = req.body || {};

  if (!transaction_ref) {
    return res.status(422).json({ message: 'Transaction reference is required.' });
  }

  const instName =
    institution_name ||
    slug.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

  if (pool) {
    const [result] = await pool.query(
      `INSERT INTO subscription_payments
       (institution_name, institution_slug, plan_name, billing_cycle, amount, currency, payment_method, transaction_ref, receipt_name, status)
       VALUES (?, ?, ?, ?, ?, 'PKR', ?, ?, ?, 'pending')`,
      [instName, slug, plan_name, billing_cycle, Number(amount), payment_method, transaction_ref, receipt_name],
    );
    const [created] = await pool.query('SELECT * FROM subscription_payments WHERE id = ?', [result.insertId]);
    return res.status(201).json({ data: created[0] });
  }

  const record = {
    id: Date.now(),
    institution_name: instName,
    institution_slug: slug,
    plan_name,
    billing_cycle,
    amount: Number(amount),
    currency: 'PKR',
    payment_method,
    transaction_ref,
    receipt_name,
    status: 'pending',
    created_at: new Date().toISOString().slice(0, 10),
  };
  memStore.payments.unshift(record);
  return res.status(201).json({ data: record });
});

// Super Admin: list, approve, reject payments
app.get('/api/v1/super-admin/payments', async (_req, res) => {
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM subscription_payments ORDER BY id DESC');
    return res.json({ data: rows });
  }
  return res.json({ data: memStore.payments });
});

app.post('/api/v1/super-admin/payments/:id/approve', async (req, res) => {
  const id = Number(req.params.id);
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM subscription_payments WHERE id = ?', [id]);
    if (!rows.length) return res.status(404).json({ message: 'Payment not found.' });
    await pool.query("UPDATE subscription_payments SET status = 'approved' WHERE id = ?", [id]);
    await pool.query(
      "UPDATE institutions SET subscription_status = 'active' WHERE slug = ?",
      [rows[0].institution_slug],
    );
    return res.json({ ok: true, status: 'approved' });
  }
  const item = memStore.payments.find((p) => p.id === id);
  if (item) {
    item.status = 'approved';
    const inst = memStore.institutions.find((i) => i.slug === item.institution_slug);
    if (inst) inst.subscription_status = 'active';
  }
  return res.json({ ok: true, status: 'approved' });
});

app.post('/api/v1/super-admin/payments/:id/reject', async (req, res) => {
  const id = Number(req.params.id);
  const { rejection_reason = '' } = req.body || {};
  if (pool) {
    await pool.query("UPDATE subscription_payments SET status = 'rejected', rejection_reason = ? WHERE id = ?", [
      rejection_reason,
      id,
    ]);
    return res.json({ ok: true, status: 'rejected' });
  }
  const item = memStore.payments.find((p) => p.id === id);
  if (item) {
    item.status = 'rejected';
    item.rejection_reason = rejection_reason;
  }
  return res.json({ ok: true, status: 'rejected' });
});

// Super Admin: institutions & applications
app.get('/api/v1/super-admin/institutions', async (_req, res) => {
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM institutions ORDER BY id DESC');
    return res.json({ data: rows });
  }
  return res.json({ data: memStore.institutions });
});

app.post('/api/v1/super-admin/institutions/:slug/status', async (req, res) => {
  const { slug } = req.params;
  const { subscription_status } = req.body || {};
  if (pool && subscription_status) {
    await pool.query('UPDATE institutions SET subscription_status = ? WHERE slug = ?', [subscription_status, slug]);
  } else {
    const inst = memStore.institutions.find((i) => i.slug === slug);
    if (inst && subscription_status) inst.subscription_status = subscription_status;
  }
  return res.json({ ok: true });
});

app.post('/api/v1/public/register-institution', async (req, res) => {
  const b = req.body || {};
  if (pool) {
    const [result] = await pool.query(
      `INSERT INTO institution_applications (institution_name, institution_type, slug, owner_name, email, phone, city, estimated_students, notes)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        b.institution_name || '',
        b.institution_type || 'school',
        b.slug || '',
        b.owner_name || '',
        b.email || '',
        b.phone || '',
        b.city || '',
        Number(b.estimated_students || 0),
        b.notes || '',
      ],
    );
    return res.status(201).json({ id: result.insertId });
  }
  const appRec = { id: Date.now(), ...b, status: 'pending', created_at: new Date().toISOString().slice(0, 10) };
  memStore.applications.unshift(appRec);
  return res.status(201).json(appRec);
});

app.get('/api/v1/super-admin/applications', async (_req, res) => {
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM institution_applications ORDER BY id DESC');
    return res.json({ data: rows });
  }
  return res.json({ data: memStore.applications });
});

// Serve built frontend static files
const distDir = fs.existsSync(path.join(__dirname, 'dist'))
  ? path.join(__dirname, 'dist')
  : path.join(__dirname, 'frontend', 'dist');

app.use(express.static(distDir));
app.use((_req, res) => {
  const indexFile = path.join(distDir, 'index.html');
  if (fs.existsSync(indexFile)) {
    return res.sendFile(indexFile);
  }
  return res.status(503).send('Frontend build not found. Run npm run build.');
});

app.listen(PORT, '0.0.0.0', () => {
  console.log(`TaleemERP server running on port ${PORT}`);
});

initDatabase();
