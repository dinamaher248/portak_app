const express = require('express');
const router = express.Router();
const { query } = require('../db');
const { authenticate } = require('../middleware/auth');
const { paginationParams, buildPaginationResponse } = require('../utils/helpers');

// GET /api/notifications
router.get('/', authenticate, async (req, res) => {
  const { page, limit, offset } = paginationParams(req.query);
  const count = await query('SELECT COUNT(*) FROM notifications WHERE user_id = $1', [req.user.id]);
  const result = await query(
    'SELECT * FROM notifications WHERE user_id = $1 ORDER BY created_at DESC LIMIT $2 OFFSET $3',
    [req.user.id, limit, offset]
  );
  const unreadCount = await query('SELECT COUNT(*) FROM notifications WHERE user_id = $1 AND is_read = false', [req.user.id]);
  res.json({
    success: true,
    ...buildPaginationResponse(result.rows, parseInt(count.rows[0].count), page, limit),
    unread: parseInt(unreadCount.rows[0].count),
  });
});

// PATCH /api/notifications/:id/read
router.patch('/:id/read', authenticate, async (req, res) => {
  await query('UPDATE notifications SET is_read = true WHERE id = $1 AND user_id = $2', [req.params.id, req.user.id]);
  res.json({ success: true });
});

// PATCH /api/notifications/read-all
router.patch('/read-all', authenticate, async (req, res) => {
  await query('UPDATE notifications SET is_read = true WHERE user_id = $1', [req.user.id]);
  res.json({ success: true });
});

// DELETE /api/notifications/:id
router.delete('/:id', authenticate, async (req, res) => {
  await query('DELETE FROM notifications WHERE id = $1 AND user_id = $2', [req.params.id, req.user.id]);
  res.json({ success: true });
});

module.exports = router;
