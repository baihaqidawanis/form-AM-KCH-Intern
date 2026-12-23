-- Role QA (read-only: report AM dan Audit Trail). Data saja, tidak mengubah skema.
-- Aman dijalankan ulang. Berhenti bila role_id 6 sudah dipakai role lain, karena
-- hak akses QA di libs/ACL.php terikat ke angka 6.
DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM "roles" WHERE "role_id" = 6 AND "role_name" <> 'QA') THEN
    RAISE EXCEPTION 'role_id 6 sudah dipakai role lain. Periksa tabel roles sebelum melanjutkan.';
  END IF;
END $$;
INSERT INTO "roles" ("role_id", "role_name") OVERRIDING SYSTEM VALUE
VALUES (6, 'QA')
ON CONFLICT ("role_id") DO NOTHING;
SELECT setval(
  pg_get_serial_sequence('"roles"', 'role_id'),
  GREATEST(6, COALESCE((SELECT MAX("role_id") FROM "roles"), 1))
);
