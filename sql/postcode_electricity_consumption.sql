-- Postcode-level electricity consumption.
-- Run against the company database.
-- CSV columns: Outcode, Postcode, Num_meters, Total_cons_kwh, Mean_cons_kwh, Median_cons_kwh.
-- Postcode is a full postcode, or the text "All postcodes" for that outcode's total.

CREATE TABLE IF NOT EXISTS postcode_electricity_consumption (
    outcode VARCHAR(4) NOT NULL,
    postcode VARCHAR(16) NOT NULL,
    num_meters INT UNSIGNED NOT NULL,
    total_cons_kwh DECIMAL(20, 8) NOT NULL,
    mean_cons_kwh DECIMAL(20, 8) NOT NULL,
    median_cons_kwh DECIMAL(20, 8) NOT NULL,
    PRIMARY KEY (outcode, postcode),
    KEY postcode_electricity_postcode (postcode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
