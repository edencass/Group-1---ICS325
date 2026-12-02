CREATE DATABASE IF NOT EXISTS scholarship_finder;
USE scholarship_finder;

CREATE TABLE IF NOT EXISTS roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    role_id INT NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_users_role (role_id),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(role_id)
);

CREATE TABLE IF NOT EXISTS states (
    state_id INT AUTO_INCREMENT PRIMARY KEY,
    state_name VARCHAR(100) NOT NULL,
    state_code CHAR(2) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS profiles (
    profile_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    first_name VARCHAR(100),
    last_name VARCHAR(100),
    grade_level VARCHAR(50),
    gpa DECIMAL(3,2),
    state_id INT,
    INDEX idx_profile_user (user_id),
    CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users(user_id),
    CONSTRAINT fk_profile_state FOREIGN KEY (state_id) REFERENCES states(state_id)
);

CREATE TABLE IF NOT EXISTS fields_of_study (
    field_id INT AUTO_INCREMENT PRIMARY KEY,
    field_name VARCHAR(150) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS profile_interests (
    interest_id INT AUTO_INCREMENT PRIMARY KEY,
    profile_id INT NOT NULL,
    field_id INT NOT NULL,
    INDEX idx_interest_profile (profile_id),
    INDEX idx_interest_field (field_id),
    CONSTRAINT fk_interest_profile FOREIGN KEY (profile_id) REFERENCES profiles(profile_id),
    CONSTRAINT fk_interest_field FOREIGN KEY (field_id) REFERENCES fields_of_study(field_id)
);

CREATE TABLE IF NOT EXISTS provider_type (
    provider_type_id INT AUTO_INCREMENT PRIMARY KEY,
    provider_type_name VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS providers (
    provider_id INT AUTO_INCREMENT PRIMARY KEY,
    provider_type_id INT NOT NULL,
    provider_name VARCHAR(255) NOT NULL,
    website VARCHAR(255),
    CONSTRAINT fk_provider_type FOREIGN KEY (provider_type_id)
        REFERENCES provider_type(provider_type_id)
);

CREATE TABLE IF NOT EXISTS scholarships (
    scholarship_id INT AUTO_INCREMENT PRIMARY KEY,
    provider_id INT NOT NULL,
    state_id INT,
    state_code CHAR(2),
    title VARCHAR(255) NOT NULL,
    description TEXT,
    discovery_source TEXT,
    amount DECIMAL(12,2),
    maximum_value DECIMAL(12,2),
    number_of_awards VARCHAR(100),
    renewable VARCHAR(20),
    deadline DATE,
    official_url VARCHAR(2048),
    scope VARCHAR(20) NOT NULL DEFAULT 'State/Local',
    is_national TINYINT(1) NOT NULL DEFAULT 0,
    open_date DATE,
    verification_date DATE,
    school_level VARCHAR(100),
    residency_requirement TEXT,
    minimum_gpa VARCHAR(50),
    financial_need_required VARCHAR(20),
    essay_required VARCHAR(20),
    recommendation_required VARCHAR(20),
    transcript_test_required VARCHAR(20),
    community_service_requirement TEXT,
    leadership_requirement VARCHAR(20),
    other_requirements TEXT,
    application_method TEXT,
