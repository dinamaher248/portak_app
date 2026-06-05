const generateOTP = () => {
  return Math.floor(100000 + Math.random() * 900000).toString();
};

const OTP_TTL_MINUTES = 10;

const getOTPExpiry = () => {
  const expiry = new Date();
  expiry.setMinutes(expiry.getMinutes() + OTP_TTL_MINUTES);
  return expiry;
};

const isOTPValid = (storedOTP, storedExpiry, inputOTP) => {
  if (!storedOTP || !storedExpiry) return false;
  if (new Date() > new Date(storedExpiry)) return false;
  return storedOTP === inputOTP;
};

module.exports = { generateOTP, getOTPExpiry, isOTPValid };
