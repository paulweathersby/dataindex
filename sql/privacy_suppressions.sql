-- Privacy suppressions for the public index.
-- Run against the company database. This records what to hide.
-- It does not change the source company or filings rows.
-- kind is one of: address, shareholders, financials, filings.

CREATE TABLE IF NOT EXISTS company_suppressions (
    company_number VARCHAR(12) NOT NULL,
    kind VARCHAR(16) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (company_number, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Individual filing descriptions are no longer suppressed.
DROP TABLE IF EXISTS filing_description_suppressions;
