const authorize = (...allowedRoles) => {
  return (req, res, next) => {
    if (!req.user) {
      return res.status(401).json({ success: false, message: 'Authentication required' });
    }
    if (!allowedRoles.includes(req.user.role)) {
      return res.status(403).json({
        success: false,
        message: `Access denied. Required role: ${allowedRoles.join(' or ')}`,
      });
    }
    next();
  };
};

const ROLES = {
  CUSTOMER: 'customer',
  CUSTOMS_AGENT: 'customs_agent',
  DRIVER: 'driver',
  WAREHOUSE_MANAGER: 'warehouse_manager',
  EMPLOYEE: 'employee',
  ADMIN: 'admin',
};

module.exports = { authorize, ROLES };
