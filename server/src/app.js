require('dotenv').config();
const express = require('express');
const cors = require('cors');
const helmet = require('helmet');
const compression = require('compression');
const morgan = require('morgan');
const rateLimit = require('express-rate-limit');
const path = require('path');

const { errorHandler, notFound } = require('./middleware/error');

// Routes
const authRoutes = require('./routes/auth');
const shipmentsRoutes = require('./routes/shipments');
const walletRoutes = require('./routes/wallet');
const notificationsRoutes = require('./routes/notifications');
const usersRoutes = require('./routes/users');
const customsRoutes = require('./routes/customs');
const operationsRoutes = require('./routes/operations');
const documentsRoutes = require('./routes/documents');
const supportRoutes = require('./routes/support');

const app = express();

// Security
app.use(helmet({ contentSecurityPolicy: false, crossOriginEmbedderPolicy: false }));
app.use(compression());
app.set('trust proxy', 1);

// Rate limiting
const limiter = rateLimit({ windowMs: 15 * 60 * 1000, max: 300, standardHeaders: true });
const authLimiter = rateLimit({ windowMs: 15 * 60 * 1000, max: 20 });
app.use('/api/', limiter);
app.use('/api/auth/', authLimiter);

// CORS — allow Flutter web and dev origins
app.use(cors({
  origin: (origin, cb) => cb(null, true),
  credentials: true,
  methods: ['GET','POST','PUT','PATCH','DELETE','OPTIONS'],
  allowedHeaders: ['Content-Type','Authorization'],
}));

// Body parsing
app.use(express.json({ limit: '10mb' }));
app.use(express.urlencoded({ extended: true, limit: '10mb' }));

// Logging
if (process.env.NODE_ENV !== 'test') {
  app.use(morgan(process.env.NODE_ENV === 'production' ? 'combined' : 'dev'));
}

// Health check
app.get('/api/health', (req, res) => res.json({ success: true, status: 'ok', timestamp: new Date().toISOString() }));

// API Routes
app.use('/api/auth', authRoutes);
app.use('/api/shipments', shipmentsRoutes);
app.use('/api/wallet', walletRoutes);
app.use('/api/notifications', notificationsRoutes);
app.use('/api/users', usersRoutes);
app.use('/api/customs', customsRoutes);
app.use('/api/operations', operationsRoutes);
app.use('/api/documents', documentsRoutes);
app.use('/api/support', supportRoutes);

// Serve Flutter web build in production
const webBuildPath = path.join(__dirname, '../../build/web');
app.use(express.static(webBuildPath));

// Catch-all: serve SPA or fallback message
app.use((req, res) => {
  const indexPath = path.join(webBuildPath, 'index.html');
  const fs = require('fs');
  if (fs.existsSync(indexPath)) {
    res.sendFile(indexPath);
  } else {
    res.json({ success: true, message: 'Portak API is running. Flutter web build not found.' });
  }
});

app.use(errorHandler);

module.exports = app;
