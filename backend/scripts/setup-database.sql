-- Local PostgreSQL setup for Portak Logistics backend (development only).
-- Run as a superuser, e.g.:  psql -U postgres -f scripts/setup-database.sql
-- IMPORTANT: replace the placeholder password below, and use the SAME value
-- for DB_PASSWORD in your local (untracked) backend/.env.

CREATE ROLE portak_user WITH LOGIN PASSWORD 'change_me_locally';
CREATE DATABASE portak_backend OWNER portak_user ENCODING 'UTF8';
GRANT ALL PRIVILEGES ON DATABASE portak_backend TO portak_user;
