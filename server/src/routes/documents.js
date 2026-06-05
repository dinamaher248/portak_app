const express = require('express');
const router = express.Router();
const multer = require('multer');
const path = require('path');
const fs = require('fs');
const { query } = require('../db');
const { authenticate } = require('../middleware/auth');

const uploadDir = path.join(__dirname, '../../uploads');
if (!fs.existsSync(uploadDir)) fs.mkdirSync(uploadDir, { recursive: true });

const storage = multer.diskStorage({
  destination: uploadDir,
  filename: (req, file, cb) => {
    const unique = `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    cb(null, `${unique}${path.extname(file.originalname)}`);
  },
});
const upload = multer({
  storage,
  limits: { fileSize: 10 * 1024 * 1024 }, // 10MB
  fileFilter: (req, file, cb) => {
    const allowed = /pdf|jpeg|jpg|png|doc|docx|xlsx|xls/;
    const ext = allowed.test(path.extname(file.originalname).toLowerCase());
    const mime = allowed.test(file.mimetype);
    cb(ext && mime ? null : new Error('Invalid file type'), ext && mime);
  },
});

// POST /api/documents/upload
router.post('/upload', authenticate, upload.single('file'), async (req, res) => {
  if (!req.file) return res.status(400).json({ success: false, message: 'No file uploaded' });
  const { shipment_id, type } = req.body;
  const url = `/api/documents/file/${req.file.filename}`;
  const result = await query(
    `INSERT INTO documents (shipment_id, user_id, name, type, url, size, mime_type, uploaded_by)
     VALUES ($1,$2,$3,$4,$5,$6,$7,$8) RETURNING *`,
    [shipment_id || null, req.user.id, req.file.originalname, type || 'other', url, req.file.size, req.file.mimetype, req.user.id]
  );
  res.status(201).json({ success: true, data: result.rows[0] });
});

// GET /api/documents/file/:filename — serve file
router.get('/file/:filename', authenticate, (req, res) => {
  const filePath = path.join(uploadDir, req.params.filename);
  if (!fs.existsSync(filePath)) return res.status(404).json({ success: false, message: 'File not found' });
  res.sendFile(filePath);
});

// GET /api/documents?shipment_id=xxx
router.get('/', authenticate, async (req, res) => {
  const { shipment_id, user_id } = req.query;
  let where = []; let params = []; let idx = 1;
  if (shipment_id) { where.push(`shipment_id = $${idx++}`); params.push(shipment_id); }
  if (user_id) { where.push(`user_id = $${idx++}`); params.push(user_id); }
  else if (!shipment_id) { where.push(`user_id = $${idx++}`); params.push(req.user.id); }
  const wc = where.length ? 'WHERE ' + where.join(' AND ') : '';
  const result = await query(`SELECT * FROM documents ${wc} ORDER BY created_at DESC`, params);
  res.json({ success: true, data: result.rows });
});

// DELETE /api/documents/:id
router.delete('/:id', authenticate, async (req, res) => {
  const doc = await query('SELECT * FROM documents WHERE id = $1', [req.params.id]);
  if (!doc.rows[0]) return res.status(404).json({ success: false, message: 'Document not found' });
  const filename = doc.rows[0].url.split('/').pop();
  const filePath = path.join(uploadDir, filename);
  if (fs.existsSync(filePath)) fs.unlinkSync(filePath);
  await query('DELETE FROM documents WHERE id = $1', [req.params.id]);
  res.json({ success: true });
});

module.exports = router;
