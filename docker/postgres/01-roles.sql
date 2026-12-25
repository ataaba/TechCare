-- Rôle applicatif : ni propriétaire ni superutilisateur, donc soumis à la Row Level Security.
CREATE ROLE techcare_app LOGIN PASSWORD 'secret' NOSUPERUSER NOBYPASSRLS;
CREATE DATABASE techcare_test OWNER techcare;
