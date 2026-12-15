import mysql from 'mysql2/promise';

async function getConnection() {
  // Buka koneksi ke TiDB Cloud dan otomatis pilih database db_dukcapil2 / DB_NAME
  const conn = await mysql.createConnection({
    host: process.env.DB_HOST,
    port: Number(process.env.DB_PORT || 4000),
    user: process.env.DB_USER,
    password: process.env.DB_PASSWORD,
    ssl: {
      minVersion: 'TLSv1.2',
      rejectUnauthorized: true
    }
  });

  const [dbs] = await conn.query('SHOW DATABASES');
  const dbNames = dbs.map(d => Object.values(d)[0]);
  const targetDb = [process.env.DB_NAME, 'db_dukcapil2', 'dukcapil_db'].find(
    name => name && dbNames.includes(name)
  ) || process.env.DB_NAME || 'db_dukcapil2';

  await conn.changeUser({ database: targetDb });
  return conn;
}

export default async function handler(req, res) {
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type');

  if (req.method === 'OPTIONS') {
    return res.status(200).end();
  }

  let conn;
  try {
    conn = await getConnection();

    // ==================== GET: AMBIL SEMUA DATA DASHBOARD & DQL ====================
    if (req.method === 'GET') {
      const [layanan] = await conn.query(
        'SELECT * FROM jenis_layanan ORDER BY id_layanan ASC'
      );

      const [petugas] = await conn.query(
        'SELECT * FROM petugas_verifikator ORDER BY id_petugas ASC'
      );

      let penduduk = [];
      try {
        const [rowsPdk] = await conn.query(`
          SELECT p.*, kk.alamat
          FROM penduduk p
          LEFT JOIN kartu_keluarga kk ON p.no_kk = kk.no_kk
          ORDER BY p.nama_lengkap ASC
        `);
        penduduk = rowsPdk;
      } catch (_) {
        const [rowsPdkSimple] = await conn.query(
          'SELECT * FROM penduduk ORDER BY nama_lengkap ASC'
        );
        penduduk = rowsPdkSimple;
      }

      // Query Permohonan menggunakan kolom asli: nik_pemohon, tgl_pengajuan, tgl_selesai
      const [permohonan] = await conn.query(`
        SELECT 
          p.id_permohonan,
          p.nik_pemohon AS nik,
          pd.nama_lengkap,
          p.id_layanan,
          jl.nama_layanan,
          p.id_petugas,
          pv.nama_petugas,
          p.tgl_pengajuan AS tanggal_pengajuan,
          p.tgl_selesai AS tanggal_selesai,
          p.status_permohonan,
          p.catatan_verifikasi AS keterangan
        FROM permohonan p
        LEFT JOIN penduduk pd ON p.nik_pemohon = pd.nik
        LEFT JOIN jenis_layanan jl ON p.id_layanan = jl.id_layanan
        LEFT JOIN petugas_verifikator pv ON p.id_petugas = pv.id_petugas
        ORDER BY p.tgl_pengajuan DESC, p.id_permohonan DESC
      `);

      // Query Dokumen Terbit menggunakan kolom asli: id_dokumen_terbit, nomor_dokumen_resmi, tgl_terbit
      let dokumen_terbit = [];
      try {
        const [rowsDok] = await conn.query(`
          SELECT 
            dt.id_dokumen_terbit AS id_dokumen,
            dt.id_permohonan,
            dt.nik_pemilik AS nik,
            pd.nama_lengkap,
            jl.nama_layanan,
            dt.nomor_dokumen_resmi AS nomor_dokumen,
            dt.tgl_terbit AS tanggal_terbit,
            dt.masa_berlaku
          FROM dokumen_terbit dt
          LEFT JOIN permohonan p ON dt.id_permohonan = p.id_permohonan
          LEFT JOIN penduduk pd ON dt.nik_pemilik = pd.nik
          LEFT JOIN jenis_layanan jl ON p.id_layanan = jl.id_layanan
          ORDER BY dt.tgl_terbit DESC, dt.id_dokumen_terbit DESC
        `);
        dokumen_terbit = rowsDok;
      } catch (_) {
        dokumen_terbit = [];
      }

      // DQL 1: Daftar Permohonan Layanan dengan Berkas Syarat Belum Lengkap (LEFT JOIN)
      let dql1 = [];
      try {
        const [rowsDql1] = await conn.query(`
          SELECT 
            p.id_permohonan,
            p.nik_pemohon AS nik,
            pd.nama_lengkap,
            jl.nama_layanan,
            p.tgl_pengajuan AS tanggal_pengajuan,
            dbp.id_detail_berkas,
            COALESCE(bs.nama_berkas, 'Belum ada berkas') AS berkas_belum_lengkap
          FROM permohonan p
          JOIN penduduk pd ON p.nik_pemohon = pd.nik
          JOIN jenis_layanan jl ON p.id_layanan = jl.id_layanan
          LEFT JOIN detail_berkas_permohonan dbp ON p.id_permohonan = dbp.id_permohonan
          LEFT JOIN berkas_syarat bs ON dbp.id_berkas = bs.id_berkas
          WHERE dbp.id_detail_berkas IS NULL OR dbp.file_unggah IS NULL
          ORDER BY p.tgl_pengajuan ASC, p.id_permohonan ASC
        `);
        dql1 = rowsDql1;
      } catch (_) {
        dql1 = [];
      }

      // DQL 2: Rata-Rata Durasi Waktu Penyelesaian Layanan per Petugas Verifikator (AVG & TIMESTAMPDIFF)
      let dql2 = [];
      try {
        const [rowsDql2] = await conn.query(`
          SELECT 
            pv.id_petugas,
            pv.nama_petugas,
            pv.nip,
            COUNT(p.id_permohonan) AS permohonan_selesai,
            ROUND(AVG(TIMESTAMPDIFF(HOUR, p.tgl_pengajuan, p.tgl_selesai)), 2) AS rata_rata_jam,
            ROUND(AVG(TIMESTAMPDIFF(HOUR, p.tgl_pengajuan, p.tgl_selesai)) / 24, 2) AS rata_rata_hari
          FROM petugas_verifikator pv
          LEFT JOIN permohonan p 
            ON pv.id_petugas = p.id_petugas 
            AND p.tgl_selesai IS NOT NULL
          GROUP BY pv.id_petugas, pv.nama_petugas, pv.nip
          ORDER BY permohonan_selesai ASC, rata_rata_jam ASC
        `);
        dql2 = rowsDql2;
      } catch (_) {
        dql2 = [];
      }

      return res.status(200).json({
        success: true,
        layanan,
        petugas,
        penduduk,
        permohonan,
        dokumen_terbit,
        dql1,
        dql2
      });
    }

    // ==================== POST: LOGIN, AKTIVASI & OPERASI CRUD ====================
    if (req.method === 'POST') {
      const body = typeof req.body === 'string' ? JSON.parse(req.body) : (req.body || {});
      const { action } = body;

      // 1. LOGIN PORTAL
      if (action === 'login') {
        const identitas = (body.identitas || '').trim();
        const password = (body.password || '').trim();

        if (!identitas || !password) {
          return res.status(400).json({ success: false, message: 'NIK / ID Petugas dan kata sandi wajib diisi.' });
        }

        const [petugasRows] = await conn.query(
          'SELECT * FROM petugas_verifikator WHERE id_petugas = ? OR nip = ? LIMIT 1',
          [identitas, identitas]
        );

        if (petugasRows.length > 0) {
          const ptg = petugasRows[0];
          if (password.length < 4) {
            return res.status(401).json({ success: false, message: 'Kata sandi minimal 4 karakter.' });
          }
          return res.status(200).json({
            success: true,
            user: {
              id: ptg.id_petugas,
              nama: ptg.nama_petugas,
              nip: ptg.nip,
              role: 'petugas'
            }
          });
        }

        const [wargaRows] = await conn.query(
          'SELECT * FROM penduduk WHERE nik = ? LIMIT 1',
          [identitas]
        );

        if (wargaRows.length > 0) {
          const wrg = wargaRows[0];
          if (password.length < 4) {
            return res.status(401).json({ success: false, message: 'Kata sandi minimal 4 karakter.' });
          }
          return res.status(200).json({
            success: true,
            user: {
              id: wrg.nik,
              nama: wrg.nama_lengkap,
              no_kk: wrg.no_kk,
              role: 'warga'
            }
          });
        }

        return res.status(404).json({
          success: false,
          message: 'NIK atau NIP/ID Petugas tidak terdaftar.'
        });
      }

      // 2. AKTIVASI / BUAT AKUN WARGA
      if (action === 'aktivasi') {
        const { nik, no_kk, nama_lengkap, tanggal_lahir } = body;
        let query = 'SELECT * FROM penduduk WHERE nik = ?';
        const params = [nik];

        if (no_kk) {
          query += ' AND no_kk = ?';
          params.push(no_kk);
        }
        if (nama_lengkap) {
          query += ' AND LOWER(nama_lengkap) = LOWER(?)';
          params.push(nama_lengkap);
        }
        if (tanggal_lahir) {
          query += ' AND tgl_lahir = ?';
          params.push(tanggal_lahir);
        }
        query += ' LIMIT 1';

        const [wargaRows] = await conn.query(query, params);
        if (wargaRows.length === 0) {
          return res.status(404).json({
            success: false,
            message: 'Data kependudukan tidak sesuai. Periksa kembali NIK, No. KK, Nama, dan Tanggal Lahir.'
          });
        }

        return res.status(200).json({ success: true, message: 'Akun warga berhasil divalidasi.' });
      }

      // 3. TAMBAH PERMOHONAN LAYANAN BARU
      if (action === 'tambah_permohonan') {
        const { nik, id_layanan, keterangan } = body;

        const [maxPrm] = await conn.query(
          'SELECT MAX(CAST(SUBSTRING(id_permohonan, 5) AS UNSIGNED)) AS max_id FROM permohonan'
        );
        const nextNum = Number(maxPrm[0]?.max_id || 15) + 1;
        const newPrm = `PRM-${String(nextNum).padStart(3, '0')}`;

        await conn.query(
          `INSERT INTO permohonan (id_permohonan, nik_pemohon, id_layanan, id_petugas, tgl_pengajuan, tgl_selesai, status_permohonan, catatan_verifikasi)
           VALUES (?, ?, ?, 'PTG-01', NOW(), NULL, 'Menunggu Berkas', ?)`,
          [newPrm, nik, id_layanan, keterangan || 'Menunggu unggahan berkas persyaratan']
        );

        // Tambahkan entri syarat berkas default agar masuk antrean kelengkapan
        try {
          const [maxDtl] = await conn.query(
            'SELECT MAX(CAST(SUBSTRING(id_detail_berkas, 5) AS UNSIGNED)) AS max_id FROM detail_berkas_permohonan'
          );
          const nextDtl = Number(maxDtl[0]?.max_id || 0) + 1;
          const newDtl = `DTL-${String(nextDtl).padStart(3, '0')}`;
          const [brks] = await conn.query('SELECT id_berkas FROM berkas_syarat ORDER BY id_berkas ASC LIMIT 1');
          if (brks.length > 0) {
            await conn.query(
              `INSERT INTO detail_berkas_permohonan (id_detail_berkas, id_permohonan, id_berkas, file_unggah, status_berkas, tgl_unggah)
               VALUES (?, ?, ?, NULL, 'Belum Diunggah', NULL)`,
              [newDtl, newPrm, brks[0].id_berkas]
            );
          }
        } catch (_) {}

        return res.status(200).json({ success: true, id_permohonan: newPrm });
      }

      // 4. VERIFIKASI / SETUJUI PERMOHONAN & TERBITKAN DOKUMEN
      if (action === 'verifikasi') {
        const { id_permohonan, status_permohonan, id_petugas } = body;

        await conn.query(
          `UPDATE detail_berkas_permohonan
           SET file_unggah = COALESCE(file_unggah, CONCAT('Dokumen_', ?, '.pdf')),
               status_berkas = 'Valid',
               tgl_unggah = COALESCE(tgl_unggah, NOW())
           WHERE id_permohonan = ?`,
          [id_permohonan, id_permohonan]
        );

        await conn.query(
          `UPDATE permohonan
           SET status_permohonan = ?,
               id_petugas = COALESCE(?, id_petugas),
               tgl_selesai = NOW(),
               catatan_verifikasi = 'Berkas lengkap & dokumen resmi diterbitkan'
           WHERE id_permohonan = ?`,
          [status_permohonan || 'Disetujui', id_petugas || 'PTG-01', id_permohonan]
        );

        // Terbitkan ke tabel dokumen_terbit jika belum ada
        const [cekTrb] = await conn.query(
          'SELECT id_dokumen_terbit FROM dokumen_terbit WHERE id_permohonan = ?',
          [id_permohonan]
        );
        if (cekTrb.length === 0) {
          const [prmRows] = await conn.query(
            'SELECT nik_pemohon FROM permohonan WHERE id_permohonan = ?',
            [id_permohonan]
          );
          if (prmRows.length > 0) {
            const nikPemilik = prmRows[0].nik_pemohon;
            const kodeWil = String(nikPemilik).slice(0, 4);
            const [maxTrb] = await conn.query(
              'SELECT MAX(CAST(SUBSTRING(id_dokumen_terbit, 5) AS UNSIGNED)) AS max_id FROM dokumen_terbit'
            );
            const nextTrb = Number(maxTrb[0]?.max_id || 0) + 1;
            const newTrb = `TRB-${String(nextTrb).padStart(3, '0')}`;
            const noDok = `DOK-${kodeWil}-2026-${String(nextTrb).padStart(3, '0')}`;

            await conn.query(
              `INSERT INTO dokumen_terbit (id_dokumen_terbit, id_permohonan, nik_pemilik, nomor_dokumen_resmi, tgl_terbit, masa_berlaku)
               VALUES (?, ?, ?, ?, CURDATE(), 'Seumur Hidup')`,
              [newTrb, id_permohonan, nikPemilik, noDok]
            );
          }
        }

        return res.status(200).json({ success: true });
      }

      // 5. UNGGAH BERKAS SYARAT (DQL 1)
      if (action === 'unggah_berkas') {
        const { id_permohonan, nama_file } = body;
        const fileFinal = nama_file || `Berkas_${id_permohonan}.pdf`;

        await conn.query(
          `UPDATE detail_berkas_permohonan
           SET file_unggah = ?, status_berkas = 'Valid', tgl_unggah = NOW()
           WHERE id_permohonan = ?`,
          [fileFinal, id_permohonan]
        );

        await conn.query(
          `UPDATE permohonan
           SET catatan_verifikasi = 'Berkas telah diunggah, siap diverifikasi'
           WHERE id_permohonan = ? AND status_permohonan != 'Disetujui'`,
          [id_permohonan]
        );

        return res.status(200).json({ success: true });
      }

      // 6. HAPUS PERMOHONAN
      if (action === 'hapus_permohonan') {
        const { id_permohonan } = body;
        await conn.query('DELETE FROM dokumen_terbit WHERE id_permohonan = ?', [id_permohonan]);
        await conn.query('DELETE FROM detail_berkas_permohonan WHERE id_permohonan = ?', [id_permohonan]);
        await conn.query('DELETE FROM permohonan WHERE id_permohonan = ?', [id_permohonan]);
        return res.status(200).json({ success: true });
      }

      return res.status(400).json({ success: false, message: 'Aksi tidak dikenali.' });
    }

    return res.status(405).json({ success: false, message: 'Method not allowed' });
  } catch (err) {
    console.error('API Dukcapil Error:', err);
    return res.status(500).json({
      success: false,
      message: `Database Error: ${err.message}`
    });
  } finally {
    if (conn) await conn.end();
  }
}