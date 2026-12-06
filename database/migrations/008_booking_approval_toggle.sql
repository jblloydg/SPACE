-- =====================================================================
-- 008 — global switch: do defense / special class / org activity
-- bookings wait for the Program Head? (leader's decision, Dec 5, 2026)
--
--   booking_approval_required = '1'  the types in booking_approval_types
--                                     (default SPECIAL, DEFENSE, ORG) wait
--                                     for approval (PENDING), as before
--   booking_approval_required = '0'  nobody waits: every type is booked
--                                     straight away (APPROVED); the type
--                                     and purpose are just the reason
--
-- Only an admin account can change it (PUT /api/v1/settings, not with an
-- API key). INSERT IGNORE keeps a value an admin already set.
-- =====================================================================

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
 ('booking_approval_required', '1', 'Do defense / special class / org activity bookings wait for the Program Head? 1 = yes, 0 = book directly');
