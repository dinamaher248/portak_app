const generateTrackingNumber = () => {
  const prefix = 'PSH';
  const num = Math.floor(10000 + Math.random() * 90000);
  const suffix = Math.random().toString(36).substring(2, 4).toUpperCase();
  return `${prefix}-${num}${suffix}`;
};

const generateEmployeeId = (prefix = 'EMP') => {
  return `${prefix}-${Date.now().toString().slice(-6)}`;
};

const paginationParams = (query) => {
  const page = Math.max(1, parseInt(query.page) || 1);
  const limit = Math.min(100, Math.max(1, parseInt(query.limit) || 20));
  const offset = (page - 1) * limit;
  return { page, limit, offset };
};

const buildPaginationResponse = (data, total, page, limit) => ({
  data,
  pagination: {
    total,
    page,
    limit,
    pages: Math.ceil(total / limit),
    hasNext: page * limit < total,
    hasPrev: page > 1,
  },
});

const sanitizeUser = (user) => {
  const { password_hash, otp_code, otp_expires_at, refresh_token, ...safe } = user;
  return safe;
};

module.exports = {
  generateTrackingNumber,
  generateEmployeeId,
  paginationParams,
  buildPaginationResponse,
  sanitizeUser,
};
