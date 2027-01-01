\set ON_ERROR_STOP on
\getenv studio_password STUDIO_PASSWORD
\getenv engine_password ENGINE_PASSWORD
CREATE ROLE cineku_app LOGIN PASSWORD :'studio_password';
CREATE ROLE cineku_engine_app LOGIN PASSWORD :'engine_password';
CREATE DATABASE cineku_studio OWNER cineku_app ENCODING 'UTF8';
CREATE DATABASE cineku_engine OWNER cineku_engine_app ENCODING 'UTF8';
REVOKE ALL ON DATABASE cineku_studio FROM PUBLIC;
REVOKE ALL ON DATABASE cineku_engine FROM PUBLIC;
REVOKE CONNECT ON DATABASE postgres, template1 FROM PUBLIC;
ALTER DATABASE cineku_studio SET timezone TO 'UTC';
ALTER DATABASE cineku_engine SET timezone TO 'UTC';
