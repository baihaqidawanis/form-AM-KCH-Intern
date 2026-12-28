-- Gabungkan area kerja Kemas dan Wrapping & Pack Cartoning menjadi satu area: Packaging.
-- Aman dijalankan berulang kali (idempoten). Tidak mengubah data historis form AM maupun master mesin.

UPDATE "users"
SET "area" = 'Packaging'
WHERE LOWER(TRIM(COALESCE("area", ''))) IN (
    'kemas',
    'wrapping & pack cartoning',
    'wrapping dan pack cartoning'
);
