-- Database schema and sample seed data for mysql-login-multi-connector
-- Compatible with MySQL 5.7+/8.0+, MariaDB (XAMPP phpMyAdmin), and MySQL Workbench

CREATE DATABASE IF NOT EXISTS college_case_study
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE college_case_study;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  department VARCHAR(100) NOT NULL
);

INSERT INTO users (full_name, email, password, department)
VALUES ('Aarav Sharma', 'aarav@example.com', 'pass1234', 'Computer Science')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);
