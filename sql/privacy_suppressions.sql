-- Privacy suppressions for the public index.
-- Run against the company database. These tables record what to hide.
-- They do not change the source company or filings rows.

CREATE TABLE IF NOT EXISTS company_suppressions (
    company_number VARCHAR(12) NOT NULL,
    kind VARCHAR(16) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (company_number, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS filing_description_suppressions (
    company_number VARCHAR(12) NOT NULL,
    transaction_id VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (company_number, transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
