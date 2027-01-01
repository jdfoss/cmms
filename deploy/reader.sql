-- Run as database owner, after creating a separate unprivileged login.
CREATE OR REPLACE VIEW report_assets AS SELECT id,site_id,name,manufacturer,location_id,status,criticality FROM assets;
CREATE OR REPLACE VIEW report_orders AS SELECT id,site_id,name,assignee,asset_id,kind,priority,status,due,completed_at FROM orders;
CREATE OR REPLACE VIEW report_plans AS SELECT id,site_id,name,asset_id,status,due,frequency FROM plans;
CREATE OR REPLACE VIEW report_parts AS SELECT id,site_id,name,sku,quantity,minimum FROM parts;
CREATE OR REPLACE VIEW report_documents AS SELECT id,site_id,name,asset_id,notes,extracted FROM documents;
GRANT SELECT ON report_assets,report_orders,report_plans,report_parts,report_documents TO jdoss_reader;
GRANT SELECT ON report_downtime,report_reliability TO jdoss_reader;
