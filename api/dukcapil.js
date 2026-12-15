const mysql = require('mysql2/promise');

const pool = mysql.createPool({
  host: process.env.DB_HOST,
  port: Number(process.env.DB_PORT || 4000),
  user: process.env.DB_USER,
  password: process.env.DB_PASSWORD,
  database: process.env.DB_NAME,
  ssl: { rejectUnauthorized: true },
  waitForConnections: true,
  connectionLimit: 5
});

module.exports = async (req, res) => {
  res.setHeader('Content-Type', 'application/json');

  try {
    if (req.method === 'GET') {
      const [penduduk] = await pool.query('SELECT nik, no_kk, nama_lengkap, tgl_lahir FROM penduduk ORDER BY nama_lengkap ASC');
      const [layanan] = await pool.query('SELECT * FROM jenis_layanan ORDER BY id_layanan ASC');
      const [petugas] = await pool.query('SELECT * FROM petugas_verifikator ORDER BY id_petugas ASC');
      const [berkas] = await pool.query('SELECT * FROM berkas_syarat ORDER BY id_berkas ASC');
      const [dokumen] = await pool.query('SELECT * FROM dokumen_terbit ORDER BY tgl_terbit DESC');

      const [permohonan] = await pool.query(`
        SELECT p.*, pd.nama_lengkap, jl.nama_layanan, pv.nama_petugas
        FROM permohonan p
        JOIN penduduk pd ON p.nik_pemohon = pd.nik
        JOIN jenis_layanan jl ON p.id_layanan = jl.id_layanan
        JOIN petugas_verifikator pv ON p.id_petugas = pv.id_petugas
        ORDER BY p.tgl_pengajuan DESC
      `);

      const [dql1] = await pool.query(`
        SELECT p.id_permohonan, p.nik_pemohon, pd.nama_lengkap AS nama_pemohon, jl.nama_layanan,
               p.tgl_pengajuan, dbp.id_detail_berkas, bs.nama_berkas AS berkas_belum_lengkap
        FROM permohonan p
        JOIN penduduk pd ON p.nik_pemohon = pd.nik
        JOIN jenis_layanan jl ON p.id_layanan = jl.id_layanan
        LEFT JOIN detail_berkas_permohonan dbp ON p.id_permohonan = dbp.id_permohonan
        LEFT JOIN berkas_syarat bs ON dbp.id_berkas = bs.id_berkas
        WHERE dbp.id_detail_berkas IS NULL OR dbp.file_unggah IS NULL
        ORDER BY p.tgl_pengajuan ASC
      `);

      const [dql2] = await pool.query(`
        SELECT pv.id_petugas, pv.nama_petugas, pv.nip,
               COUNT(p.id_permohonan) AS total_permohonan_selesai,
               ROUND(AVG(TIMESTAMPDIFF(HOUR, p.tgl_pengajuan, p.tgl_selesai)), 2) AS rata_rata_durasi_jam,
               ROUND(AVG(TIMESTAMPDIFF(HOUR, p.tgl_pengajuan, p.tgl_selesai)) / 24, 2) AS rata_rata_durasi_hari
        FROM petugas_verifikator pv
        LEFT JOIN permohonan p ON pv.id_petugas = p.id_petugas AND p.tgl_selesai IS NOT NULL
        GROUP BY pv.id_petugas, pv.nama_petugas, pv.nip
        ORDER BY rata_rata_durasi_jam ASC
      `);

      return res.status(200).json({ penduduk, layanan, petugas, berkas, dokumen, permohonan, dql1, dql2 });
    }

    if (req.method === 'POST') {
      const { action, payload } = req.body;

      if (action === 'login') {
        const { identifier, password } = payload;
        if (!password || password.length < 4) {
          return res.status(400).json({ error: 'Kata sandi minimal 4 karakter.' });
        }
        const [ptgRows] = await pool.query('SELECT * FROM petugas_verifikator WHERE id_petugas = ? OR nip = ? LIMIT 1', [identifier, identifier]);
        if (ptgRows.length > 0) {
          const p = ptgRows[0];
          return res.status(200).json({ user: { role: 'petugas', id: p.id_petugas, nama: p.nama_petugas, nip: p.nip } });
        }
        const [wrgRows] = await pool.query('SELECT * FROM penduduk WHERE nik = ? LIMIT 1', [identifier]);
        if (wrgRows.length > 0) {
          const w = wrgRows[0];
          return res.status(200).json({ user: { role: 'warga', nik: w.nik, no_kk: w.no_kk, nama: w.nama_lengkap } });
        }
        return res.status(404).json({ error: 'NIK atau NIP/ID Petugas tidak terdaftar.' });
      }

      if (action === 'register') {
        const { nik, no_kk, nama, tgl_lahir } = payload;
        const [rows] = await pool.query(
          'SELECT * FROM penduduk WHERE nik = ? AND no_kk = ? AND LOWER(nama_lengkap) = LOWER(?) AND tgl_lahir = ? LIMIT 1',
          [nik, no_kk, nama, tgl_lahir]
        );
        if (rows.length > 0) {
          const w = rows[0];
          return res.status(200).json({ user: { role: 'warga', nik: w.nik, no_kk: w.no_kk, nama: w.nama_lengkap } });
        }
        return res.status(400).json({ error: 'Data kependudukan tidak sesuai.' });
      }

      if (action === 'create') {
        const { nik_pemohon, id_layanan, id_petugas, id_berkas } = payload;
        const [[{ max_id }]] = await pool.query('SELECT COALESCE(MAX(CAST(SUBSTRING(id_permohonan, 5) AS UNSIGNED)), 0) AS max_id FROM permohonan');
        const newPrm = 'PRM-' + String(Number(max_id) + 1).padStart(3, '0');

        await pool.query(
          `INSERT INTO permohonan (id_permohonan, nik_pemohon, id_layanan, id_petugas, tgl_pengajuan, tgl_selesai, status_permohonan, catatan_verifikasi)
           VALUES (?, ?, ?, ?, NOW(), NULL, 'Menunggu Berkas', 'Menunggu unggahan berkas persyaratan')`,
          [newPrm, nik_pemohon, id_layanan, id_petugas || 'PTG-01']
        );

        const [[{ max_dtl }]] = await pool.query('SELECT COALESCE(MAX(CAST(SUBSTRING(id_detail_berkas, 5) AS UNSIGNED)), 0) AS max_dtl FROM detail_berkas_permohonan');
        const newDtl = 'DTL-' + String(Number(max_dtl) + 1).padStart(3, '0');

        await pool.query(
          `INSERT INTO detail_berkas_permohonan (id_detail_berkas, id_permohonan, id_berkas, file_unggah, status_berkas, tgl_unggah)
           VALUES (?, ?, ?, NULL, 'Belum Diunggah', NULL)`,
          [newDtl, newPrm, id_berkas]
        );

        return res.status(200).json({ message: `Permohonan ${newPrm} berhasil diajukan.` });
      }

      if (action === 'upload') {
        const { id_detail_berkas, id_permohonan, role } = payload;
        const fileName = `Berkas_${id_permohonan}_${id_detail_berkas}.pdf`;
        const statusB = role === 'petugas' ? 'Valid' : 'Menunggu Verifikasi';

        await pool.query(
          'UPDATE detail_berkas_permohonan SET file_unggah = ?, status_berkas = ?, tgl_unggah = NOW() WHERE id_detail_berkas = ?',
          [fileName, statusB, id_detail_berkas]
        );
        await pool.query(
          "UPDATE permohonan SET catatan_verifikasi = 'Berkas telah diunggah, siap diverifikasi' WHERE id_permohonan = ? AND status_permohonan != 'Disetujui'",
          [id_permohonan]
        );
        return res.status(200).json({ message: 'Berkas persyaratan berhasil diunggah.' });
      }

      if (action === 'approve') {
        const { id_permohonan } = payload;
        await pool.query(
          `UPDATE detail_berkas_permohonan
           SET file_unggah = COALESCE(file_unggah, CONCAT('Dokumen_', ?, '.pdf')),
               status_berkas = 'Valid',
               tgl_unggah = COALESCE(tgl_unggah, NOW())
           WHERE id_permohonan = ?`,
          [id_permohonan, id_permohonan]
        );
        await pool.query(
          `UPDATE permohonan
           SET status_permohonan = 'Disetujui', tgl_selesai = NOW(), catatan_verifikasi = 'Berkas lengkap & dokumen resmi diterbitkan'
           WHERE id_permohonan = ?`,
          [id_permohonan]
        );

        const [existing] = await pool.query('SELECT * FROM dokumen_terbit WHERE id_permohonan = ?', [id_permohonan]);
        if (existing.length === 0) {
          const [[prm]] = await pool.query('SELECT * FROM permohonan WHERE id_permohonan = ?', [id_permohonan]);
          const [[{ max_trb }]] = await pool.query('SELECT COALESCE(MAX(CAST(SUBSTRING(id_dokumen_terbit, 5) AS UNSIGNED)), 0) AS max_trb FROM dokumen_terbit');
          const nextTrb = Number(max_trb) + 1;
          const newTrb = 'TRB-' + String(nextTrb).padStart(3, '0');
          const noDok = `DOK-${prm.nik_pemohon.slice(0, 4)}-2026-${String(nextTrb).padStart(3, '0')}`;

          await pool.query(
            `INSERT INTO dokumen_terbit (id_dokumen_terbit, id_permohonan, nik_pemilik, nomor_dokumen_resmi, tgl_terbit, masa_berlaku)
             VALUES (?, ?, ?, ?, CURDATE(), 'Seumur Hidup')`,
            [newTrb, id_permohonan, prm.nik_pemohon, noDok]
          );
        }
        return res.status(200).json({ message: `Permohonan ${id_permohonan} disetujui dan dokumen resmi diterbitkan.` });
      }

      if (action === 'delete') {
        const { id_permohonan } = payload;
        await pool.query('DELETE FROM dokumen_terbit WHERE id_permohonan = ?', [id_permohonan]);
        await pool.query('DELETE FROM detail_berkas_permohonan WHERE id_permohonan = ?', [id_permohonan]);
        await pool.query('DELETE FROM permohonan WHERE id_permohonan = ?', [id_permohonan]);
        return res.status(200).json({ message: `Permohonan ${id_permohonan} berhasil dihapus.` });
      }
    }

    return res.status(405).json({ error: 'Method tidak didukung' });
  } catch (err) {
    return res.status(500).json({ error: err.message });
  }
};