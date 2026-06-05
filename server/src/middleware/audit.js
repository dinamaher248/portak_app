const { query } = require('../db');

const auditLog = (action, entityType) => async (req, res, next) => {
  const originalJson = res.json.bind(res);
  res.json = async (body) => {
    if (body.success && req.user) {
      try {
        await query(
          `INSERT INTO audit_logs (user_id, action, entity_type, entity_id, ip_address, user_agent)
           VALUES ($1, $2, $3, $4, $5, $6)`,
          [
            req.user.id,
            action,
            entityType,
            body.data?.id || req.params.id || null,
            req.ip,
            req.get('User-Agent'),
          ]
        );
      } catch (_) {}
    }
    return originalJson(body);
  };
  next();
};

module.exports = { auditLog };
