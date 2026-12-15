BEGIN;

CREATE TABLE IF NOT EXISTS users (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'customer'
        CHECK (role IN ('customer', 'admin')),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS credit_cases (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL,
    bureau VARCHAR(80) NOT NULL,
    item_type VARCHAR(100) NOT NULL,
    creditor_name VARCHAR(190) NOT NULL,
    account_reference VARCHAR(80) DEFAULT NULL,
    reported_information TEXT NOT NULL,
    reason_disputed TEXT NOT NULL,
    requested_resolution TEXT NOT NULL,
    evidence_summary TEXT DEFAULT NULL,
    generated_letter TEXT DEFAULT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'draft'
        CHECK (status IN (
            'draft',
            'ready_for_review',
            'sent',
            'response_received',
            'closed'
        )),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_credit_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS funding_applications (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL,
    applicant_type VARCHAR(20) NOT NULL
        CHECK (applicant_type IN ('business', 'individual')),
    applicant_name VARCHAR(190) NOT NULL,
    business_name VARCHAR(190) DEFAULT NULL,
    industry VARCHAR(120) DEFAULT NULL,
    time_in_business VARCHAR(80) DEFAULT NULL,
    monthly_revenue DECIMAL(14,2) DEFAULT NULL,
    requested_amount DECIMAL(14,2) NOT NULL,
    funding_purpose TEXT NOT NULL,
    state_code CHAR(2) DEFAULT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'submitted'
        CHECK (status IN (
            'submitted',
            'in_review',
            'more_information_needed',
            'matched',
            'closed'
        )),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_funding_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS lenders (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    product_type VARCHAR(120) NOT NULL,
    min_monthly_revenue DECIMAL(14,2) DEFAULT NULL,
    min_time_in_business_months INTEGER DEFAULT NULL,
    min_amount DECIMAL(14,2) DEFAULT NULL,
    max_amount DECIMAL(14,2) DEFAULT NULL,
    states_supported VARCHAR(255) DEFAULT NULL,
    application_url VARCHAR(500) DEFAULT NULL,
    verified SMALLINT NOT NULL DEFAULT 0
        CHECK (verified IN (0, 1)),
    active SMALLINT NOT NULL DEFAULT 1
        CHECK (active IN (0, 1)),
    criteria_notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS audit_events (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT DEFAULT NULL,
    event_name VARCHAR(120) NOT NULL,
    details VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_credit_user
    ON credit_cases(user_id);

CREATE INDEX IF NOT EXISTS idx_funding_user
    ON funding_applications(user_id);

CREATE INDEX IF NOT EXISTS idx_audit_user
    ON audit_events(user_id);

CREATE OR REPLACE FUNCTION update_modified_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS update_credit_cases
    ON credit_cases;

CREATE TRIGGER update_credit_cases
BEFORE UPDATE ON credit_cases
FOR EACH ROW
EXECUTE FUNCTION update_modified_column();

COMMIT;
