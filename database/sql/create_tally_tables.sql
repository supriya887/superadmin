-- Run on pgsql_billing database

CREATE TABLE IF NOT EXISTS tally_invoices (
    id BIGSERIAL PRIMARY KEY,
    order_id BIGINT NULL,
    order_no VARCHAR(191) NULL,
    invoice_no VARCHAR(191) NOT NULL,
    invoice_date DATE NULL,
    tally_ref VARCHAR(191) NULL,
    irn VARCHAR(191) NULL,
    subtotal NUMERIC(15, 2) NULL,
    gst_amount NUMERIC(15, 2) NULL,
    total_amount NUMERIC(15, 2) NULL,
    pdf_url TEXT NULL,
    status VARCHAR(50) NULL DEFAULT 'saved',
    raw_payload JSONB NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

CREATE INDEX IF NOT EXISTS tally_invoices_order_id_index ON tally_invoices (order_id);
CREATE INDEX IF NOT EXISTS tally_invoices_order_no_index ON tally_invoices (order_no);
CREATE INDEX IF NOT EXISTS tally_invoices_invoice_no_index ON tally_invoices (invoice_no);

ALTER TABLE orders ADD COLUMN IF NOT EXISTS tally_sync_status VARCHAR(50) NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS tally_ref VARCHAR(191) NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS tally_synced_at TIMESTAMP NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS tally_invoice_no VARCHAR(191) NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS tally_invoice_date DATE NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS tally_invoice_pdf_url TEXT NULL;
