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
  backups: [],
  students: [],
  studentBlacklist: [],
  employees: [],
  staffBlacklist: [],
  records: {},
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

    await pool.query(`
      CREATE TABLE IF NOT EXISTS tenant_backups (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        institution_slug VARCHAR(255) NOT NULL,
        institution_name VARCHAR(255) NOT NULL,
        backup_type VARCHAR(50) DEFAULT 'manual',
        snapshot_json LONGTEXT NOT NULL,
        created_by VARCHAR(255) DEFAULT 'system',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      )
    `);

    await pool.query(`
      CREATE TABLE IF NOT EXISTS students (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        institution_slug VARCHAR(255) NOT NULL,
        branch_id INT DEFAULT 1,
        branch_name VARCHAR(255) DEFAULT 'Main Campus',
        admission_no VARCHAR(100) NOT NULL,
        full_name VARCHAR(255) NOT NULL,
        gender VARCHAR(30) DEFAULT 'male',
        dob VARCHAR(30) NULL,
        phone VARCHAR(100) NULL,
        email VARCHAR(255) NULL,
        city VARCHAR(100) NULL,
        father_name VARCHAR(255) DEFAULT 'Guardian',
        father_phone VARCHAR(100) DEFAULT '',
        placement VARCHAR(255) DEFAULT 'Class 9 • Section A',
        admission_status VARCHAR(50) DEFAULT 'enrolled',
        monthly_fee_pkr INT DEFAULT 0,
        details_json LONGTEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      )
    `);
    try {
      await pool.query('ALTER TABLE students ADD COLUMN details_json LONGTEXT NULL');
    } catch {
      // column already exists
    }

    await pool.query(`
      CREATE TABLE IF NOT EXISTS app_records (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        scope VARCHAR(255) NOT NULL,
        module_key VARCHAR(100) NOT NULL,
        data_json LONGTEXT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_scope_module (scope, module_key)
      )
    `);

    await pool.query(`
      CREATE TABLE IF NOT EXISTS student_blacklist (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        institution_slug VARCHAR(255) NOT NULL,
        student_name VARCHAR(255) NOT NULL,
        admission_no VARCHAR(100) NULL,
        b_form VARCHAR(100) NULL,
        father_cnic VARCHAR(100) NULL,
        father_phone VARCHAR(100) NULL,
        action_type VARCHAR(30) DEFAULT 'terminated',
        reason TEXT NOT NULL,
        status VARCHAR(30) DEFAULT 'active',
        whitelist_note TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      )
    `);

    await pool.query(`
      CREATE TABLE IF NOT EXISTS employees (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        institution_slug VARCHAR(255) NOT NULL,
        branch_id INT DEFAULT 1,
        branch_name VARCHAR(255) DEFAULT 'Main Campus',
        employee_code VARCHAR(100) NOT NULL,
        full_name VARCHAR(255) NOT NULL,
        category VARCHAR(50) DEFAULT 'teaching',
        designation VARCHAR(100) DEFAULT 'Lecturer',
        phone VARCHAR(100) DEFAULT '',
        cnic VARCHAR(100) NULL,
        employment_type VARCHAR(50) DEFAULT 'permanent',
        lifecycle_status VARCHAR(50) DEFAULT 'joining',
        joining_date VARCHAR(30) NULL,
        basic_salary_pkr INT DEFAULT 0,
        gross_salary_pkr INT DEFAULT 0,
        net_salary_pkr INT DEFAULT 0,
        details_json LONGTEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      )
    `);

    await pool.query(`
      CREATE TABLE IF NOT EXISTS staff_blacklist (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        institution_slug VARCHAR(255) NOT NULL,
        staff_name VARCHAR(255) NOT NULL,
        employee_code VARCHAR(100) NULL,
        cnic VARCHAR(100) NULL,
        phone VARCHAR(100) NULL,
        action_type VARCHAR(30) DEFAULT 'terminated',
        reason TEXT NOT NULL,
        status VARCHAR(30) DEFAULT 'active',
        whitelist_note TEXT NULL,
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

// Unified live key-value module store (MySQL-backed for all Super Admin & Tenant tabs)
app.get('/api/v1/store/:scope/:moduleKey', async (req, res) => {
  const { scope, moduleKey } = req.params;
  if (pool) {
    const [rows] = await pool.query(
      'SELECT data_json FROM app_records WHERE scope = ? AND module_key = ?',
      [scope, moduleKey],
    );
    if (!rows.length) return res.json({ data: null });
    try {
      return res.json({ data: JSON.parse(rows[0].data_json) });
    } catch {
      return res.json({ data: null });
    }
  }
  const key = `${scope}::${moduleKey}`;
  return res.json({ data: memStore.records[key] ?? null });
});

app.put('/api/v1/store/:scope/:moduleKey', async (req, res) => {
  const { scope, moduleKey } = req.params;
  const payload = req.body?.data !== undefined ? req.body.data : req.body;
  if (pool) {
    await pool.query(
      `INSERT INTO app_records (scope, module_key, data_json)
       VALUES (?, ?, ?)
       ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)`,
      [scope, moduleKey, JSON.stringify(payload)],
    );
    return res.json({ ok: true });
  }
  memStore.records[`${scope}::${moduleKey}`] = payload;
  return res.json({ ok: true });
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

// Institution: list, register, and bulk-import students
app.get('/api/v1/app/:slug/students', async (req, res) => {
  const { slug } = req.params;
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM students WHERE institution_slug = ? ORDER BY id DESC', [slug]);
    const formatted = rows.map((r) => {
      let details = null;
      try {
        if (r.details_json) details = JSON.parse(r.details_json);
      } catch {
        // ignore
      }
      return { ...r, details };
    });
    return res.json({ data: formatted });
  }
  return res.json({ data: memStore.students.filter((s) => s.institution_slug === slug) });
});

app.post('/api/v1/app/:slug/students', async (req, res) => {
  const { slug } = req.params;
  const b = req.body || {};
  if (!b.full_name) {
    return res.status(422).json({ message: 'Student full_name is required.' });
  }
  const status = b.is_draft ? 'pending' : (b.admission_status || 'enrolled');
  const fatherName = b.parent?.father_name || b.father_name || 'Guardian';
  const fatherPhone = b.parent?.father_phone || b.father_phone || '';
  const monthlyFee = Number(b.monthly_fee_pkr ?? b.fee?.monthly_fee ?? 0);
  const detailsObj = b.details || b;

  if (pool) {
    const [result] = await pool.query(
      `INSERT INTO students
       (institution_slug, branch_id, branch_name, admission_no, full_name, gender, dob, phone, email, city, father_name, father_phone, placement, admission_status, monthly_fee_pkr, details_json)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        slug,
        Number(b.branch_id || 1),
        b.branch_name || 'Main Campus',
        b.admission_no || `ADM-${Date.now()}`,
        b.full_name,
        b.gender || 'male',
        b.dob || null,
        b.phone || null,
        b.email || null,
        b.city || null,
        fatherName,
        fatherPhone,
        b.placement || 'Class 9 • Section A',
        status,
        monthlyFee,
        JSON.stringify(detailsObj),
      ],
    );
    const [created] = await pool.query('SELECT * FROM students WHERE id = ?', [result.insertId]);
    return res.status(201).json({ data: { ...created[0], details: detailsObj } });
  }

  const rec = {
    id: Date.now(),
    institution_slug: slug,
    branch_id: Number(b.branch_id || 1),
    branch_name: b.branch_name || 'Main Campus',
    admission_no: b.admission_no || `ADM-${Date.now()}`,
    full_name: b.full_name,
    gender: b.gender || 'male',
    dob: b.dob || '',
    phone: b.phone || '',
    email: b.email || '',
    city: b.city || '',
    father_name: fatherName,
    father_phone: fatherPhone,
    placement: b.placement || 'Class 9 • Section A',
    admission_status: status,
    monthly_fee_pkr: monthlyFee,
    details: detailsObj,
    created_at: new Date().toISOString(),
  };
  memStore.students.unshift(rec);
  return res.status(201).json({ data: rec });
});

app.post('/api/v1/app/:slug/students/import', async (req, res) => {
  const { slug } = req.params;
  const rows = Array.isArray(req.body?.students) ? req.body.students : [];
  let imported = 0;
  const createdRows = [];

  for (const r of rows) {
    if (!r.full_name) continue;
    const adm = r.admission_no || `ADM-${Date.now()}-${imported}`;
    if (pool) {
      const [existing] = await pool.query(
        'SELECT id FROM students WHERE institution_slug = ? AND admission_no = ?',
        [slug, adm],
      );
      if (!existing.length) {
        const detailsObj = r.details || r;
        const [ins] = await pool.query(
          `INSERT INTO students (institution_slug, branch_id, branch_name, admission_no, full_name, gender, dob, phone, email, city, father_name, father_phone, placement, admission_status, monthly_fee_pkr, details_json)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            slug,
            Number(r.branch_id || 1),
            r.branch_name || 'Main Campus',
            adm,
            r.full_name,
            r.gender || 'male',
            r.dob || null,
            r.phone || null,
            r.email || null,
            r.city || null,
            r.father_name || 'Guardian',
            r.father_phone || '',
            r.placement || 'Class 9 • Section A',
            r.admission_status || 'enrolled',
            Number(r.monthly_fee_pkr || 0),
            JSON.stringify(detailsObj),
          ],
        );
        const [row] = await pool.query('SELECT * FROM students WHERE id = ?', [ins.insertId]);
        createdRows.push({ ...row[0], details: detailsObj });
        imported++;
      }
    } else if (!memStore.students.some((s) => s.institution_slug === slug && s.admission_no === adm)) {
      const rec = {
        id: Date.now() + imported,
        institution_slug: slug,
        branch_id: Number(r.branch_id || 1),
        branch_name: r.branch_name || 'Main Campus',
        admission_no: adm,
        full_name: r.full_name,
        father_name: r.father_name || 'Guardian',
        father_phone: r.father_phone || '',
        placement: r.placement || 'Class 9 • Section A',
        admission_status: r.admission_status || 'enrolled',
        monthly_fee_pkr: Number(r.monthly_fee_pkr || 0),
      };
      memStore.students.unshift(rec);
      createdRows.push(rec);
      imported++;
    }
  }
  return res.status(201).json({ ok: true, imported, data: createdRows });
});

app.put('/api/v1/app/:slug/students/:id', async (req, res) => {
  const { slug, id } = req.params;
  const b = req.body || {};
  const detailsObj = b.details || b;
  if (pool) {
    await pool.query(
      `UPDATE students
       SET full_name = ?, gender = ?, dob = ?, phone = ?, email = ?, city = ?, father_name = ?, father_phone = ?, placement = ?, admission_status = ?, monthly_fee_pkr = ?, details_json = ?
       WHERE institution_slug = ? AND id = ?`,
      [
        b.full_name || '',
        b.gender || 'male',
        b.dob || null,
        b.phone || null,
        b.email || null,
        b.city || null,
        b.father_name || 'Guardian',
        b.father_phone || '',
        b.placement || '',
        b.admission_status || 'enrolled',
        Number(b.monthly_fee_pkr || 0),
        JSON.stringify(detailsObj),
        slug,
        Number(id),
      ],
    );
    return res.json({ ok: true });
  }
  const idx = memStore.students.findIndex((s) => s.institution_slug === slug && Number(s.id) === Number(id));
  if (idx >= 0) {
    memStore.students[idx] = { ...memStore.students[idx], ...b, details: detailsObj };
  }
  return res.json({ ok: true });
});

app.delete('/api/v1/app/:slug/students/:id', async (req, res) => {
  const { slug, id } = req.params;
  if (pool) {
    await pool.query('DELETE FROM students WHERE institution_slug = ? AND id = ?', [slug, Number(id)]);
  } else {
    memStore.students = memStore.students.filter((s) => !(s.institution_slug === slug && Number(s.id) === Number(id)));
  }
  return res.json({ ok: true });
});

app.get('/api/v1/app/:slug/students/blacklist', async (req, res) => {
  const { slug } = req.params;
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM student_blacklist WHERE institution_slug = ? ORDER BY id DESC', [slug]);
    return res.json({ data: rows });
  }
  return res.json({ data: memStore.studentBlacklist.filter((b) => b.institution_slug === slug) });
});

app.post('/api/v1/app/:slug/students/:id/terminate', async (req, res) => {
  const { slug, id } = req.params;
  const {
    action_type = 'terminated',
    reason = 'Terminated by School Admin',
    student_name,
    admission_no,
    b_form,
    father_cnic,
    father_phone,
  } = req.body || {};

  if (pool) {
    await pool.query("UPDATE students SET admission_status = 'withdrawn' WHERE institution_slug = ? AND id = ?", [
      slug,
      Number(id),
    ]);
    const [ins] = await pool.query(
      `INSERT INTO student_blacklist (institution_slug, student_name, admission_no, b_form, father_cnic, father_phone, action_type, reason, status)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')`,
      [slug, student_name || 'Student', admission_no || null, b_form || null, father_cnic || null, father_phone || null, action_type, reason],
    );
    const [created] = await pool.query('SELECT * FROM student_blacklist WHERE id = ?', [ins.insertId]);
    return res.status(201).json({ data: created[0] });
  }

  const st = memStore.students.find((s) => s.institution_slug === slug && Number(s.id) === Number(id));
  if (st) st.admission_status = 'withdrawn';
  const entry = {
    id: Date.now(),
    institution_slug: slug,
    student_name: student_name || st?.full_name || 'Student',
    admission_no: admission_no || st?.admission_no || null,
    b_form: b_form || null,
    father_cnic: father_cnic || null,
    father_phone: father_phone || st?.father_phone || null,
    action_type,
    reason,
    status: 'active',
    created_at: new Date().toISOString(),
  };
  memStore.studentBlacklist.unshift(entry);
  return res.status(201).json({ data: entry });
});

app.post('/api/v1/app/:slug/students/blacklist/:id/whitelist', async (req, res) => {
  const { slug, id } = req.params;
  const { whitelist_note = 'Whitelisted by School Admin' } = req.body || {};
  if (pool) {
    await pool.query(
      "UPDATE student_blacklist SET status = 'whitelisted', whitelist_note = ? WHERE institution_slug = ? AND id = ?",
      [whitelist_note, slug, Number(id)],
    );
    return res.json({ ok: true });
  }
  const item = memStore.studentBlacklist.find((b) => b.institution_slug === slug && Number(b.id) === Number(id));
  if (item) {
    item.status = 'whitelisted';
    item.whitelist_note = whitelist_note;
  }
  return res.json({ ok: true });
});

app.post('/api/v1/app/:slug/students/check-blacklist', async (req, res) => {
  const { slug } = req.params;
  const { full_name = '', b_form = '', father_cnic = '', father_phone = '' } = req.body || {};
  const nameClean = String(full_name).trim().toLowerCase();
  const bFormClean = String(b_form).trim();
  const cnicClean = String(father_cnic).trim();
  const phoneClean = String(father_phone).trim();

  let rows = [];
  if (pool) {
    const [dbRows] = await pool.query(
      "SELECT * FROM student_blacklist WHERE institution_slug = ? AND status = 'active' ORDER BY id DESC",
      [slug],
    );
    rows = dbRows;
  } else {
    rows = memStore.studentBlacklist.filter((b) => b.institution_slug === slug && b.status === 'active');
  }

  const match = rows.find((r) => {
    if (bFormClean && r.b_form && r.b_form.trim() === bFormClean) return true;
    if (cnicClean && r.father_cnic && r.father_cnic.trim() === cnicClean) return true;
    if (phoneClean && r.father_phone && r.father_phone.trim() === phoneClean && nameClean && r.student_name.toLowerCase() === nameClean) return true;
    if (nameClean && r.student_name.toLowerCase() === nameClean && !bFormClean && !cnicClean) return true;
    return false;
  });

  return res.json({ match: match || null });
});

// Institution: staff / employees CRUD, import, terminate, blacklist & whitelist
app.get('/api/v1/app/:slug/employees', async (req, res) => {
  const { slug } = req.params;
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM employees WHERE institution_slug = ? ORDER BY id DESC', [slug]);
    const formatted = rows.map((r) => {
      let details = null;
      try {
        if (r.details_json) details = JSON.parse(r.details_json);
      } catch {
        // ignore
      }
      return { ...r, details };
    });
    return res.json({ data: formatted });
  }
  return res.json({ data: memStore.employees.filter((e) => e.institution_slug === slug) });
});

app.post('/api/v1/app/:slug/employees', async (req, res) => {
  const { slug } = req.params;
  const b = req.body || {};
  if (!b.full_name) {
    return res.status(422).json({ message: 'Employee full_name is required.' });
  }
  const detailsObj = b.details || b;
  const basic = Number(b.basic_salary_pkr ?? b.salary?.basic_salary ?? 0);
  const gross = Number(b.gross_salary_pkr ?? basic);
  const net = Number(b.net_salary_pkr ?? gross);

  if (pool) {
    const [result] = await pool.query(
      `INSERT INTO employees
       (institution_slug, branch_id, branch_name, employee_code, full_name, category, designation, phone, cnic, employment_type, lifecycle_status, joining_date, basic_salary_pkr, gross_salary_pkr, net_salary_pkr, details_json)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        slug,
        Number(b.branch_id || 1),
        b.branch_name || 'Main Campus',
        b.employee_code || `EMP-${Date.now()}`,
        b.full_name,
        b.category || 'teaching',
        b.designation || 'Lecturer',
        b.phone || '',
        b.cnic || detailsObj.cnic || null,
        b.employment_type || 'permanent',
        b.is_draft ? 'joining' : (b.lifecycle_status || 'joining'),
        b.joining_date || new Date().toISOString().slice(0, 10),
        basic,
        gross,
        net,
        JSON.stringify(detailsObj),
      ],
    );
    const [created] = await pool.query('SELECT * FROM employees WHERE id = ?', [result.insertId]);
    return res.status(201).json({ data: { ...created[0], details: detailsObj } });
  }

  const rec = {
    id: Date.now(),
    institution_slug: slug,
    branch_id: Number(b.branch_id || 1),
    branch_name: b.branch_name || 'Main Campus',
    employee_code: b.employee_code || `EMP-${Date.now()}`,
    full_name: b.full_name,
    category: b.category || 'teaching',
    designation: b.designation || 'Lecturer',
    phone: b.phone || '',
    cnic: b.cnic || detailsObj.cnic || '',
    employment_type: b.employment_type || 'permanent',
    lifecycle_status: b.is_draft ? 'joining' : (b.lifecycle_status || 'joining'),
    joining_date: b.joining_date || new Date().toISOString().slice(0, 10),
    basic_salary_pkr: basic,
    gross_salary_pkr: gross,
    net_salary_pkr: net,
    details: detailsObj,
    created_at: new Date().toISOString(),
  };
  memStore.employees.unshift(rec);
  return res.status(201).json({ data: rec });
});

app.post('/api/v1/app/:slug/employees/import', async (req, res) => {
  const { slug } = req.params;
  const rows = Array.isArray(req.body?.employees) ? req.body.employees : [];
  let imported = 0;
  const createdRows = [];

  for (const r of rows) {
    if (!r.full_name) continue;
    const code = r.employee_code || `EMP-${Date.now()}-${imported}`;
    const detailsObj = r.details || r;
    if (pool) {
      const [existing] = await pool.query(
        'SELECT id FROM employees WHERE institution_slug = ? AND employee_code = ?',
        [slug, code],
      );
      if (!existing.length) {
        const [ins] = await pool.query(
          `INSERT INTO employees (institution_slug, branch_id, branch_name, employee_code, full_name, category, designation, phone, cnic, employment_type, lifecycle_status, joining_date, basic_salary_pkr, gross_salary_pkr, net_salary_pkr, details_json)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            slug,
            Number(r.branch_id || 1),
            r.branch_name || 'Main Campus',
            code,
            r.full_name,
            r.category || 'teaching',
            r.designation || 'Lecturer',
            r.phone || '',
            r.cnic || detailsObj.cnic || null,
            r.employment_type || 'permanent',
            r.lifecycle_status || 'joining',
            r.joining_date || new Date().toISOString().slice(0, 10),
            Number(r.basic_salary_pkr || 0),
            Number(r.gross_salary_pkr || r.net_salary_pkr || 0),
            Number(r.net_salary_pkr || 0),
            JSON.stringify(detailsObj),
          ],
        );
        const [row] = await pool.query('SELECT * FROM employees WHERE id = ?', [ins.insertId]);
        createdRows.push({ ...row[0], details: detailsObj });
        imported++;
      }
    } else if (!memStore.employees.some((e) => e.institution_slug === slug && e.employee_code === code)) {
      const rec = { id: Date.now() + imported, institution_slug: slug, ...r, employee_code: code, details: detailsObj };
      memStore.employees.unshift(rec);
      createdRows.push(rec);
      imported++;
    }
  }
  return res.status(201).json({ ok: true, imported, data: createdRows });
});

app.put('/api/v1/app/:slug/employees/:id', async (req, res) => {
  const { slug, id } = req.params;
  const b = req.body || {};
  const detailsObj = b.details || b;
  if (pool) {
    await pool.query(
      `UPDATE employees
       SET full_name = ?, category = ?, designation = ?, phone = ?, cnic = ?, employment_type = ?, lifecycle_status = ?, joining_date = ?, basic_salary_pkr = ?, gross_salary_pkr = ?, net_salary_pkr = ?, details_json = ?
       WHERE institution_slug = ? AND id = ?`,
      [
        b.full_name || '',
        b.category || 'teaching',
        b.designation || 'Lecturer',
        b.phone || '',
        b.cnic || detailsObj.cnic || null,
        b.employment_type || 'permanent',
        b.lifecycle_status || 'joining',
        b.joining_date || null,
        Number(b.basic_salary_pkr || 0),
        Number(b.gross_salary_pkr || 0),
        Number(b.net_salary_pkr || 0),
        JSON.stringify(detailsObj),
        slug,
        Number(id),
      ],
    );
    return res.json({ ok: true });
  }
  const idx = memStore.employees.findIndex((e) => e.institution_slug === slug && Number(e.id) === Number(id));
  if (idx >= 0) memStore.employees[idx] = { ...memStore.employees[idx], ...b, details: detailsObj };
  return res.json({ ok: true });
});

app.delete('/api/v1/app/:slug/employees/:id', async (req, res) => {
  const { slug, id } = req.params;
  if (pool) {
    await pool.query('DELETE FROM employees WHERE institution_slug = ? AND id = ?', [slug, Number(id)]);
  } else {
    memStore.employees = memStore.employees.filter((e) => !(e.institution_slug === slug && Number(e.id) === Number(id)));
  }
  return res.json({ ok: true });
});

app.get('/api/v1/app/:slug/employees/blacklist', async (req, res) => {
  const { slug } = req.params;
  if (pool) {
    const [rows] = await pool.query('SELECT * FROM staff_blacklist WHERE institution_slug = ? ORDER BY id DESC', [slug]);
    return res.json({ data: rows });
  }
  return res.json({ data: memStore.staffBlacklist.filter((b) => b.institution_slug === slug) });
});

app.post('/api/v1/app/:slug/employees/:id/terminate', async (req, res) => {
  const { slug, id } = req.params;
  const {
    action_type = 'terminated',
    reason = 'Terminated by School Admin',
    staff_name,
    employee_code,
    cnic,
    phone,
  } = req.body || {};

  if (pool) {
    await pool.query("UPDATE employees SET lifecycle_status = 'termination' WHERE institution_slug = ? AND id = ?", [
      slug,
      Number(id),
    ]);
    const [ins] = await pool.query(
      `INSERT INTO staff_blacklist (institution_slug, staff_name, employee_code, cnic, phone, action_type, reason, status)
       VALUES (?, ?, ?, ?, ?, ?, ?, 'active')`,
      [slug, staff_name || 'Staff', employee_code || null, cnic || null, phone || null, action_type, reason],
    );
    const [created] = await pool.query('SELECT * FROM staff_blacklist WHERE id = ?', [ins.insertId]);
    return res.status(201).json({ data: created[0] });
  }

  const emp = memStore.employees.find((e) => e.institution_slug === slug && Number(e.id) === Number(id));
  if (emp) emp.lifecycle_status = 'termination';
  const entry = {
    id: Date.now(),
    institution_slug: slug,
    staff_name: staff_name || emp?.full_name || 'Staff',
    employee_code: employee_code || emp?.employee_code || null,
    cnic: cnic || null,
    phone: phone || emp?.phone || null,
    action_type,
    reason,
    status: 'active',
    created_at: new Date().toISOString(),
  };
  memStore.staffBlacklist.unshift(entry);
  return res.status(201).json({ data: entry });
});

app.post('/api/v1/app/:slug/employees/blacklist/:id/whitelist', async (req, res) => {
  const { slug, id } = req.params;
  const { whitelist_note = 'Whitelisted by School Admin' } = req.body || {};
  if (pool) {
    await pool.query(
      "UPDATE staff_blacklist SET status = 'whitelisted', whitelist_note = ? WHERE institution_slug = ? AND id = ?",
      [whitelist_note, slug, Number(id)],
    );
    return res.json({ ok: true });
  }
  const item = memStore.staffBlacklist.find((b) => b.institution_slug === slug && Number(b.id) === Number(id));
  if (item) {
    item.status = 'whitelisted';
    item.whitelist_note = whitelist_note;
  }
  return res.json({ ok: true });
});

app.post('/api/v1/app/:slug/employees/check-blacklist', async (req, res) => {
  const { slug } = req.params;
  const { full_name = '', cnic = '', phone = '' } = req.body || {};
  const nameClean = String(full_name).trim().toLowerCase();
  const cnicClean = String(cnic).trim();
  const phoneClean = String(phone).trim();

  let rows = [];
  if (pool) {
    const [dbRows] = await pool.query(
      "SELECT * FROM staff_blacklist WHERE institution_slug = ? AND status = 'active' ORDER BY id DESC",
      [slug],
    );
    rows = dbRows;
  } else {
    rows = memStore.staffBlacklist.filter((b) => b.institution_slug === slug && b.status === 'active');
  }

  const match = rows.find((r) => {
    if (cnicClean && r.cnic && r.cnic.trim() === cnicClean) return true;
    if (phoneClean && r.phone && r.phone.trim() === phoneClean && nameClean && r.staff_name.toLowerCase() === nameClean) return true;
    if (nameClean && r.staff_name.toLowerCase() === nameClean && !cnicClean) return true;
    return false;
  });

  return res.json({ match: match || null });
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

async function buildTenantSnapshot(slug) {
  const scope = `tenant:${slug}`;
  if (pool) {
    const [instRows] = await pool.query('SELECT * FROM institutions WHERE slug = ?', [slug]);
    const [payRows] = await pool.query('SELECT * FROM subscription_payments WHERE institution_slug = ? ORDER BY id DESC', [slug]);
    const [appRows] = await pool.query('SELECT * FROM institution_applications WHERE slug = ? ORDER BY id DESC', [slug]);
    const [studentRows] = await pool.query('SELECT * FROM students WHERE institution_slug = ? ORDER BY id DESC', [slug]);
    const [recRows] = await pool.query('SELECT module_key, data_json FROM app_records WHERE scope = ?', [scope]);
    const modules = {};
    for (const r of recRows) {
      try {
        modules[r.module_key] = JSON.parse(r.data_json);
      } catch {
        // ignore
      }
    }
    return {
      version: '1.0',
      exported_at: new Date().toISOString(),
      institution_slug: slug,
      institution: instRows[0] || null,
      subscription_payments: payRows,
      applications: appRows,
      students: studentRows,
      modules,
    };
  }
  const modules = {};
  for (const [k, v] of Object.entries(memStore.records)) {
    if (k.startsWith(`${scope}::`)) {
      modules[k.slice(scope.length + 2)] = v;
    }
  }
  return {
    version: '1.0',
    exported_at: new Date().toISOString(),
    institution_slug: slug,
    institution: memStore.institutions.find((i) => i.slug === slug) || null,
    subscription_payments: memStore.payments.filter((p) => p.institution_slug === slug),
    applications: memStore.applications.filter((a) => a.slug === slug),
    students: memStore.students.filter((s) => s.institution_slug === slug),
    modules,
  };
}

async function saveTenantBackup(slug, backupType, createdBy, extraPayload = null) {
  const snapshot = await buildTenantSnapshot(slug);
  if (extraPayload) {
    snapshot.workspace_data = extraPayload;
  }
  const instName =
    snapshot.institution?.name ||
    extraPayload?.institution_name ||
    slug.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

  if (pool) {
    const [result] = await pool.query(
      'INSERT INTO tenant_backups (institution_slug, institution_name, backup_type, snapshot_json, created_by) VALUES (?, ?, ?, ?, ?)',
      [slug, instName, backupType, JSON.stringify(snapshot), createdBy],
    );
    const [rows] = await pool.query('SELECT * FROM tenant_backups WHERE id = ?', [result.insertId]);
    return { backup: rows[0], snapshot };
  }

  const backup = {
    id: Date.now(),
    institution_slug: slug,
    institution_name: instName,
    backup_type: backupType,
    snapshot_json: JSON.stringify(snapshot),
    created_by: createdBy,
    created_at: new Date().toISOString(),
  };
  memStore.backups.unshift(backup);
  return { backup, snapshot };
}

async function restoreTenantSnapshot(slug, snapshot) {
  const inst = snapshot.institution;
  const payments = Array.isArray(snapshot.subscription_payments) ? snapshot.subscription_payments : [];
  const students = Array.isArray(snapshot.students) ? snapshot.students : [];

  if (pool) {
    if (inst) {
      await pool.query(
        `INSERT INTO institutions (name, slug, institution_type, owner_name, email, phone, city, status, subscription_status, custom_fee_pkr, billing_cycle, branches_count, ends_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           status = VALUES(status),
           subscription_status = VALUES(subscription_status),
           custom_fee_pkr = VALUES(custom_fee_pkr),
           billing_cycle = VALUES(billing_cycle),
           ends_at = VALUES(ends_at)`,
        [
          inst.name || slug,
          slug,
          inst.institution_type || 'school',
          inst.owner_name || '',
          inst.email || '',
          inst.phone || '',
          inst.city || '',
          inst.status || 'active',
          inst.subscription_status || 'active',
          Number(inst.custom_fee_pkr || 5000),
          inst.billing_cycle || 'monthly',
          Number(inst.branches_count || 1),
          inst.ends_at ? String(inst.ends_at).slice(0, 10) : null,
        ],
      );
    }

    for (const p of payments) {
      const [existing] = await pool.query(
        'SELECT id FROM subscription_payments WHERE institution_slug = ? AND transaction_ref = ?',
        [slug, p.transaction_ref || ''],
      );
      if (!existing.length && p.transaction_ref) {
        await pool.query(
          `INSERT INTO subscription_payments (institution_name, institution_slug, plan_name, billing_cycle, amount, currency, payment_method, transaction_ref, receipt_name, status)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            p.institution_name || inst?.name || slug,
            slug,
            p.plan_name || 'Professional',
            p.billing_cycle || 'monthly',
            Number(p.amount || 5000),
            p.currency || 'PKR',
            p.payment_method || 'jazzcash',
            p.transaction_ref,
            p.receipt_name || null,
            p.status || 'pending',
          ],
        );
      }
    }
    for (const s of students) {
      const [existingStudent] = await pool.query(
        'SELECT id FROM students WHERE institution_slug = ? AND admission_no = ?',
        [slug, s.admission_no || ''],
      );
      if (!existingStudent.length && s.full_name) {
        await pool.query(
          `INSERT INTO students (institution_slug, branch_id, branch_name, admission_no, full_name, father_name, father_phone, placement, admission_status, monthly_fee_pkr)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
          [
            slug,
            Number(s.branch_id || 1),
            s.branch_name || 'Main Campus',
            s.admission_no || `ADM-${Date.now()}`,
            s.full_name,
            s.father_name || 'Guardian',
            s.father_phone || '',
            s.placement || 'Class 9 • Section A',
            s.admission_status || 'enrolled',
            Number(s.monthly_fee_pkr || 0),
          ],
        );
      }
    }
    return { restored_payments: payments.length, restored_students: students.length };
  }

  if (inst && !memStore.institutions.some((i) => i.slug === slug)) {
    memStore.institutions.unshift({ ...inst, slug });
  }
  for (const p of payments) {
    if (!memStore.payments.some((x) => x.institution_slug === slug && x.transaction_ref === p.transaction_ref)) {
      memStore.payments.unshift({ ...p, institution_slug: slug });
    }
  }
  for (const s of students) {
    if (!memStore.students.some((x) => x.institution_slug === slug && x.admission_no === s.admission_no)) {
      memStore.students.unshift({ ...s, institution_slug: slug });
    }
  }
  return { restored_payments: payments.length, restored_students: students.length };
}

// School Admin: export & import own tenant backup
app.get('/api/v1/app/:slug/backup/export', async (req, res) => {
  const { slug } = req.params;
  const { snapshot } = await saveTenantBackup(slug, 'admin_export', 'institution_admin');
  return res.json({ data: snapshot });
});

app.post('/api/v1/app/:slug/backup/import', async (req, res) => {
  const { slug } = req.params;
  const snapshot = req.body?.snapshot || req.body;
  if (!snapshot || typeof snapshot !== 'object') {
    return res.status(400).json({ message: 'Invalid backup JSON file.' });
  }
  const result = await restoreTenantSnapshot(slug, snapshot);
  return res.json({ ok: true, ...result, snapshot });
});

// Super Admin: list backups, create backup, restore returning tenant, or remove tenant data
app.get('/api/v1/super-admin/backups', async (_req, res) => {
  if (pool) {
    const [rows] = await pool.query(
      'SELECT id, institution_slug, institution_name, backup_type, created_by, created_at, snapshot_json FROM tenant_backups ORDER BY id DESC',
    );
    return res.json({ data: rows });
  }
  return res.json({ data: memStore.backups });
});

app.post('/api/v1/super-admin/institutions/:slug/backup', async (req, res) => {
  const { slug } = req.params;
  const { backup, snapshot } = await saveTenantBackup(slug, 'manual', 'super_admin', req.body?.workspace_data || null);
  return res.status(201).json({ data: backup, snapshot });
});

app.post('/api/v1/super-admin/institutions/:slug/restore', async (req, res) => {
  const { slug } = req.params;
  let snapshot = req.body?.snapshot || null;

  if (!snapshot && req.body?.backup_id) {
    const backupId = Number(req.body.backup_id);
    if (pool) {
      const [rows] = await pool.query('SELECT snapshot_json FROM tenant_backups WHERE id = ?', [backupId]);
      if (rows.length) snapshot = JSON.parse(rows[0].snapshot_json);
    } else {
      const found = memStore.backups.find((b) => b.id === backupId);
      if (found) snapshot = JSON.parse(found.snapshot_json);
    }
  }

  if (!snapshot) {
    return res.status(404).json({ message: 'Backup snapshot not found.' });
  }

  const result = await restoreTenantSnapshot(slug, snapshot);
  return res.json({ ok: true, ...result, snapshot });
});

app.delete('/api/v1/super-admin/institutions/:slug/data', async (req, res) => {
  const { slug } = req.params;
  const createBackup = req.body?.create_backup !== false && req.query.backup !== 'false';
  let backupInfo = null;

  if (createBackup) {
    const saved = await saveTenantBackup(slug, 'pre_delete', 'super_admin');
    backupInfo = { id: saved.backup.id, institution_slug: slug };
  }

  if (pool) {
    await pool.query('DELETE FROM app_records WHERE scope = ?', [`tenant:${slug}`]);
    await pool.query('DELETE FROM students WHERE institution_slug = ?', [slug]);
    await pool.query('DELETE FROM subscription_payments WHERE institution_slug = ?', [slug]);
    await pool.query('DELETE FROM institution_applications WHERE slug = ?', [slug]);
    await pool.query('DELETE FROM institutions WHERE slug = ?', [slug]);
  } else {
    for (const k of Object.keys(memStore.records)) {
      if (k.startsWith(`tenant:${slug}::`)) delete memStore.records[k];
    }
    memStore.students = memStore.students.filter((s) => s.institution_slug !== slug);
    memStore.payments = memStore.payments.filter((p) => p.institution_slug !== slug);
    memStore.applications = memStore.applications.filter((a) => a.slug !== slug);
    memStore.institutions = memStore.institutions.filter((i) => i.slug !== slug);
  }

  return res.json({ ok: true, backed_up: createBackup, backup: backupInfo });
});

app.delete('/api/v1/super-admin/backups/:id', async (req, res) => {
  const id = Number(req.params.id);
  if (pool) {
    await pool.query('DELETE FROM tenant_backups WHERE id = ?', [id]);
  } else {
    memStore.backups = memStore.backups.filter((b) => b.id !== id);
  }
  return res.json({ ok: true });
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
