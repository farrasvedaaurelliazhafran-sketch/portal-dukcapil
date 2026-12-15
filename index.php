<?php
session_start();
require_once 'koneksi.php';

$flash_msg = "";
$flash_type = "success";

if (isset($_POST['aksi_login'])) {
    $id_login = mysqli_real_escape_string($conn, trim($_POST['identifier']));
    $pass_login = trim($_POST['password']);

    $q_ptg = mysqli_query($conn, "SELECT * FROM petugas_verifikator WHERE id_petugas = '$id_login' OR nip = '$id_login' LIMIT 1");
    if ($ptg = mysqli_fetch_assoc($q_ptg)) {
        if (strlen($pass_login) < 4) {
            $flash_msg = "Kata sandi minimal 4 karakter.";
            $flash_type = "error";
        } else {
            $_SESSION['user'] = [
                'role' => 'petugas',
                'id'   => $ptg['id_petugas'],
                'nama' => $ptg['nama_petugas'],
                'nip'  => $ptg['nip']
            ];
            header("Location: index.php");
            exit;
        }
    } else {
        $q_wrg = mysqli_query($conn, "SELECT * FROM penduduk WHERE nik = '$id_login' LIMIT 1");
        if ($wrg = mysqli_fetch_assoc($q_wrg)) {
            if (strlen($pass_login) < 4) {
                $flash_msg = "Kata sandi minimal 4 karakter.";
                $flash_type = "error";
            } else {
                $_SESSION['user'] = [
                    'role'  => 'warga',
                    'nik'   => $wrg['nik'],
                    'no_kk' => $wrg['no_kk'],
                    'nama'  => $wrg['nama_lengkap']
                ];
                header("Location: index.php");
                exit;
            }
        } else {
            $flash_msg = "NIK atau NIP/ID Petugas tidak terdaftar.";
            $flash_type = "error";
        }
    }
}

if (isset($_POST['aksi_register'])) {
    $nik       = mysqli_real_escape_string($conn, trim($_POST['reg_nik']));
    $no_kk     = mysqli_real_escape_string($conn, trim($_POST['reg_kk']));
    $nama      = mysqli_real_escape_string($conn, trim($_POST['reg_nama']));
    $tgl_lahir = mysqli_real_escape_string($conn, trim($_POST['reg_tgl_lahir']));

    $q_cek = mysqli_query($conn, "SELECT * FROM penduduk WHERE nik = '$nik' AND no_kk = '$no_kk' AND LOWER(nama_lengkap) = LOWER('$nama') AND tgl_lahir = '$tgl_lahir' LIMIT 1");
    if ($wrg = mysqli_fetch_assoc($q_cek)) {
        $_SESSION['user'] = [
            'role'  => 'warga',
            'nik'   => $wrg['nik'],
            'no_kk' => $wrg['no_kk'],
            'nama'  => $wrg['nama_lengkap']
        ];
        header("Location: index.php");
        exit;
    } else {
        $flash_msg = "Data kependudukan tidak sesuai. Periksa kembali NIK, No. KK, Nama, dan Tanggal Lahir.";
        $flash_type = "error";
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

$user = $_SESSION['user'] ?? null;

if ($user && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['tambah_permohonan'])) {
        $nik_pemohon = ($user['role'] === 'warga')
            ? $user['nik']
            : mysqli_real_escape_string($conn, $_POST['nik_pemohon']);
        $id_layanan = mysqli_real_escape_string($conn, $_POST['id_layanan']);
        $id_petugas = ($user['role'] === 'warga')
            ? 'PTG-01'
            : mysqli_real_escape_string($conn, $_POST['id_petugas']);
        $id_berkas  = mysqli_real_escape_string($conn, $_POST['id_berkas']);

        $q_max = mysqli_query($conn, "SELECT MAX(CAST(SUBSTRING(id_permohonan, 5) AS UNSIGNED)) AS max_id FROM permohonan");
        $next_num = (int)mysqli_fetch_assoc($q_max)['max_id'] + 1;
        $new_prm = "PRM-" . str_pad($next_num, 3, "0", STR_PAD_LEFT);
        $now = date("Y-m-d H:i:s");

        $sql_ins = "INSERT INTO permohonan (id_permohonan, nik_pemohon, id_layanan, id_petugas, tgl_pengajuan, tgl_selesai, status_permohonan, catatan_verifikasi)
                    VALUES ('$new_prm', '$nik_pemohon', '$id_layanan', '$id_petugas', '$now', NULL, 'Menunggu Berkas', 'Menunggu unggahan berkas persyaratan')";
        if (mysqli_query($conn, $sql_ins)) {
            $q_dtl_max = mysqli_query($conn, "SELECT MAX(CAST(SUBSTRING(id_detail_berkas, 5) AS UNSIGNED)) AS max_id FROM detail_berkas_permohonan");
            $next_dtl = (int)mysqli_fetch_assoc($q_dtl_max)['max_id'] + 1;
            $new_dtl = "DTL-" . str_pad($next_dtl, 3, "0", STR_PAD_LEFT);

            mysqli_query($conn, "INSERT INTO detail_berkas_permohonan (id_detail_berkas, id_permohonan, id_berkas, file_unggah, status_berkas, tgl_unggah)
                                 VALUES ('$new_dtl', '$new_prm', '$id_berkas', NULL, 'Belum Diunggah', NULL)");
            $flash_msg = "Permohonan $new_prm berhasil diajukan.";
        } else {
            $flash_msg = "Terjadi kesalahan saat menyimpan permohonan.";
            $flash_type = "error";
        }
    }

    if (isset($_POST['unggah_berkas'])) {
        $id_dtl = mysqli_real_escape_string($conn, $_POST['id_detail_berkas']);
        $id_prm = mysqli_real_escape_string($conn, $_POST['id_permohonan']);
        $nama_file = "Berkas_" . $id_prm . "_" . $id_dtl . ".pdf";
        $now = date("Y-m-d H:i:s");
        $status_b = ($user['role'] === 'petugas') ? 'Valid' : 'Menunggu Verifikasi';

        mysqli_query($conn, "UPDATE detail_berkas_permohonan 
                             SET file_unggah = '$nama_file', status_berkas = '$status_b', tgl_unggah = '$now'
                             WHERE id_detail_berkas = '$id_dtl'");
        mysqli_query($conn, "UPDATE permohonan 
                             SET catatan_verifikasi = 'Berkas telah diunggah, siap diverifikasi'
                             WHERE id_permohonan = '$id_prm' AND status_permohonan != 'Disetujui'");
        $flash_msg = "Berkas persyaratan berhasil diunggah.";
    }

    if (isset($_POST['setujui_permohonan']) && $user['role'] === 'petugas') {
        $id_prm = mysqli_real_escape_string($conn, $_POST['id_permohonan']);
        $now = date("Y-m-d H:i:s");
        $today = date("Y-m-d");

        mysqli_query($conn, "UPDATE detail_berkas_permohonan 
                             SET file_unggah = COALESCE(file_unggah, CONCAT('Dokumen_', '$id_prm', '.pdf')),
                                 status_berkas = 'Valid',
                                 tgl_unggah = COALESCE(tgl_unggah, '$now')
                             WHERE id_permohonan = '$id_prm'");

        mysqli_query($conn, "UPDATE permohonan 
                             SET status_permohonan = 'Disetujui',
                                 tgl_selesai = '$now',
                                 catatan_verifikasi = 'Berkas lengkap & dokumen resmi diterbitkan'
                             WHERE id_permohonan = '$id_prm'");

        $cek_trb = mysqli_query($conn, "SELECT * FROM dokumen_terbit WHERE id_permohonan = '$id_prm'");
        if (mysqli_num_rows($cek_trb) === 0) {
            $q_prm = mysqli_query($conn, "SELECT * FROM permohonan WHERE id_permohonan = '$id_prm'");
            $d_prm = mysqli_fetch_assoc($q_prm);
            $nik_pemilik = $d_prm['nik_pemohon'];
            $kode_wil = substr($nik_pemilik, 0, 4);

            $q_trb_max = mysqli_query($conn, "SELECT MAX(CAST(SUBSTRING(id_dokumen_terbit, 5) AS UNSIGNED)) AS max_id FROM dokumen_terbit");
            $next_trb = (int)mysqli_fetch_assoc($q_trb_max)['max_id'] + 1;
            $new_trb = "TRB-" . str_pad($next_trb, 3, "0", STR_PAD_LEFT);
            $no_dok = "DOK-" . $kode_wil . "-2026-" . str_pad($next_trb, 3, "0", STR_PAD_LEFT);

            mysqli_query($conn, "INSERT INTO dokumen_terbit (id_dokumen_terbit, id_permohonan, nik_pemilik, nomor_dokumen_resmi, tgl_terbit, masa_berlaku)
                                 VALUES ('$new_trb', '$id_prm', '$nik_pemilik', '$no_dok', '$today', 'Seumur Hidup')");
        }
        $flash_msg = "Permohonan $id_prm disetujui dan dokumen resmi telah diterbitkan.";
    }

    if (isset($_POST['hapus_permohonan']) && $user['role'] === 'petugas') {
        $id_prm = mysqli_real_escape_string($conn, $_POST['id_permohonan']);
        mysqli_query($conn, "DELETE FROM dokumen_terbit WHERE id_permohonan = '$id_prm'");
        mysqli_query($conn, "DELETE FROM detail_berkas_permohonan WHERE id_permohonan = '$id_prm'");
        mysqli_query($conn, "DELETE FROM permohonan WHERE id_permohonan = '$id_prm'");
        $flash_msg = "Permohonan $id_prm berhasil dihapus.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Sistem Informasi Layanan Administrasi Kependudukan (Dukcapil)</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
    body {
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      background-color: #F4F6F9;
      color: #0F172A;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col">

<?php if (!$user): ?>
  <header class="bg-[#1E3A5F] text-white border-b border-[#152A45] sticky top-0 z-30 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-lg bg-white/10 border border-white/20 flex items-center justify-center font-extrabold text-lg">
          DK
        </div>
        <div>
          <div class="text-sm sm:text-base font-bold leading-tight">Portal Layanan Dukcapil</div>
          <div class="text-[11px] text-slate-300">Dinas Kependudukan dan Pencatatan Sipil</div>
        </div>
      </div>
      <div class="flex items-center gap-2 sm:gap-3">
        <button type="button" onclick="switchAuthTab('login')" class="px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-semibold text-white bg-white/10 hover:bg-white/20 border border-white/20">
          Masuk
        </button>
        <button type="button" onclick="switchAuthTab('register')" class="px-3.5 py-1.5 rounded-lg text-xs sm:text-sm font-semibold text-white bg-[#2563EB] hover:bg-[#1D4ED8] shadow-sm">
          Aktivasi Akun
        </button>
      </div>
    </div>
  </header>

  <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8 lg:py-12 grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
    <section class="lg:col-span-7 space-y-6">
      <div class="bg-[#1E3A5F] text-white rounded-2xl p-6 sm:p-8 shadow-md border border-[#152A45]">
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white/10 text-slate-100 border border-white/15 mb-4">
          <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
          Pelayanan Administrasi Kependudukan Terpadu
        </span>
        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight leading-snug">
          Urus Dokumen Kependudukan Secara Mandiri, Transparan, dan Terpantau
        </h1>
        <p class="mt-3 text-sm sm:text-base text-slate-200 leading-relaxed">
          Portal resmi pelayanan administrasi kependudukan bagi masyarakat dan petugas verifikator untuk mengelola pengajuan dokumen secara digital dari awal hingga terbit.
        </p>

        <div class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-3.5">
          <div class="bg-white/10 border border-white/15 rounded-xl p-4">
            <div class="text-xs font-bold uppercase tracking-wider text-blue-200 mb-1">01. Pengajuan</div>
            <div class="font-semibold text-sm text-white">Permohonan Layanan</div>
            <p class="text-xs text-slate-300 mt-1">Ajukan KTP-el, KK, Akta Kelahiran, Pindah Datang, hingga Legalisir dokumen.</p>
          </div>
          <div class="bg-white/10 border border-white/15 rounded-xl p-4">
            <div class="text-xs font-bold uppercase tracking-wider text-blue-200 mb-1">02. Verifikasi</div>
            <div class="font-semibold text-sm text-white">Cek Status Berkas</div>
            <p class="text-xs text-slate-300 mt-1">Pantau kelengkapan syarat dan hasil pemeriksaan petugas verifikator secara langsung.</p>
          </div>
          <div class="bg-white/10 border border-white/15 rounded-xl p-4">
            <div class="text-xs font-bold uppercase tracking-wider text-emerald-300 mb-1">03. Penerbitan</div>
            <div class="font-semibold text-sm text-white">Dokumen Terbit</div>
            <p class="text-xs text-slate-300 mt-1">Akses nomor dokumen kependudukan resmi dan masa berlakunya setelah disetujui.</p>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-2xl p-6 border border-[#E2E8F0] shadow-sm">
        <div class="flex items-start gap-3.5">
          <div class="w-10 h-10 rounded-xl bg-blue-50 text-[#2563EB] flex items-center justify-center shrink-0 font-bold">
            !
          </div>
          <div>
            <h2 class="text-base font-bold text-[#1E3A5F]">Persiapan Sebelum Mengakses Layanan</h2>
            <p class="text-xs sm:text-sm text-slate-600 mt-1 leading-relaxed">
              Pastikan Anda telah menyiapkan data identitas kependudukan yang terdaftar pada basis data Dukcapil sebelum melakukan aktivasi akun atau pengajuan layanan:
            </p>
            <ul class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs sm:text-sm text-slate-700">
              <li class="flex items-center gap-2 bg-[#F4F6F9] px-3 py-2 rounded-lg border border-[#E2E8F0]">
                <span class="w-2 h-2 rounded-full bg-[#2563EB]"></span>
                <span><strong>16 Digit NIK</strong> (Nomor Induk Kependudukan)</span>
              </li>
              <li class="flex items-center gap-2 bg-[#F4F6F9] px-3 py-2 rounded-lg border border-[#E2E8F0]">
                <span class="w-2 h-2 rounded-full bg-[#2563EB]"></span>
                <span><strong>16 Digit No. KK</strong> (Nomor Kartu Keluarga)</span>
              </li>
              <li class="flex items-center gap-2 bg-[#F4F6F9] px-3 py-2 rounded-lg border border-[#E2E8F0]">
                <span class="w-2 h-2 rounded-full bg-[#15803D]"></span>
                <span><strong>Nama Lengkap & Tanggal Lahir</strong> sesuai KTP/KK</span>
              </li>
              <li class="flex items-center gap-2 bg-[#F4F6F9] px-3 py-2 rounded-lg border border-[#E2E8F0]">
                <span class="w-2 h-2 rounded-full bg-[#15803D]"></span>
                <span><strong>Berkas Syarat Digital</strong> (PDF/Scan dokumen pendukung)</span>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </section>

    <section id="authCard" class="lg:col-span-5 bg-white rounded-2xl border border-[#E2E8F0] shadow-md overflow-hidden">
      <div class="grid grid-cols-2 border-b border-[#E2E8F0] bg-[#F4F6F9]">
        <button id="tabBtnLogin" type="button" onclick="switchAuthTab('login')" class="py-3.5 text-sm font-bold text-[#1E3A5F] bg-white border-b-2 border-[#2563EB] transition">
          Masuk Portal
        </button>
        <button id="tabBtnRegister" type="button" onclick="switchAuthTab('register')" class="py-3.5 text-sm font-semibold text-slate-500 hover:text-[#1E3A5F] transition">
          Aktivasi Akun Warga
        </button>
      </div>

      <?php if ($flash_msg): ?>
        <div class="mx-6 mt-4 p-3 rounded-xl border text-xs font-medium <?= $flash_type === 'error' ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>">
          <?= htmlspecialchars($flash_msg) ?>
        </div>
      <?php endif; ?>

      <div id="authPanelLogin" class="p-6 space-y-4">
        <div>
          <h3 class="text-lg font-bold text-[#1E3A5F]">Masuk ke Sistem Layanan</h3>
          <p class="text-xs text-slate-500 mt-0.5">Gunakan <strong>NIK</strong> untuk akun Warga atau <strong>NIP / ID Petugas</strong> untuk Petugas Verifikator.</p>
        </div>

        <form method="POST" class="space-y-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">NIK (Warga) atau NIP / ID Petugas</label>
            <input id="loginIdentifier" name="identifier" type="text" required placeholder="Contoh: PTG-01 atau 3578011205900001"
              class="w-full px-3.5 py-2.5 text-sm rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]" />
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Kata Sandi</label>
            <div class="relative">
              <input id="loginPassword" name="password" type="password" required placeholder="Masukkan kata sandi akun"
                class="w-full px-3.5 py-2.5 pr-11 text-sm rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]" />
              <button type="button" onclick="togglePass()" class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-500 hover:text-[#1E3A5F]">
                👁
              </button>
            </div>
          </div>

          <button type="submit" name="aksi_login" class="w-full py-2.5 px-4 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white font-semibold text-sm shadow-sm">
            Masuk Sekarang
          </button>
        </form>

        <div class="pt-3 border-t border-[#E2E8F0]">
          <div class="flex items-center justify-between mb-2">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Akses Cepat Simulasi</span>
            <span id="demoStatusText" class="text-[11px] font-semibold text-emerald-700"></span>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <button type="button" onclick="fillDemoAccount('petugas')" class="text-left p-2.5 rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] hover:bg-emerald-50 hover:border-emerald-200 transition">
              <div class="text-xs font-bold text-[#15803D]">Akun Petugas Verifikator</div>
              <div class="text-[11px] text-slate-500 truncate">Andi Wijaya (PTG-01)</div>
            </button>
            <button type="button" onclick="fillDemoAccount('warga')" class="text-left p-2.5 rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] hover:bg-blue-50 hover:border-blue-200 transition">
              <div class="text-xs font-bold text-[#1E3A5F]">Akun Warga / Pemohon</div>
              <div class="text-[11px] text-slate-500 truncate">Budi Santoso (3578011205900001)</div>
            </button>
          </div>
        </div>
      </div>

      <div id="authPanelRegister" class="p-6 space-y-4 hidden">
        <div>
          <h3 class="text-lg font-bold text-[#1E3A5F]">Aktivasi Akun Warga</h3>
          <p class="text-xs text-slate-500 mt-0.5">Validasi data identitas kependudukan Anda untuk mengakses layanan mandiri.</p>
        </div>

        <form method="POST" class="space-y-3">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">NIK (16 Digit)</label>
              <input name="reg_nik" type="text" maxlength="16" required placeholder="357801..."
                class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor KK (16 Digit)</label>
              <input name="reg_kk" type="text" maxlength="16" required placeholder="357801..."
                class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap</label>
              <input name="reg_nama" type="text" required placeholder="Sesuai KTP/KK"
                class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Lahir</label>
              <input name="reg_tgl_lahir" type="date" required
                class="w-full px-3 py-2 text-sm rounded-lg border border-[#E2E8F0] bg-[#F4F6F9] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]" />
            </div>
          </div>

          <button type="submit" name="aksi_register" class="w-full py-2.5 px-4 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white font-semibold text-sm shadow-sm">
            Validasi Data & Masuk Portal
          </button>
        </form>
      </div>
    </section>
  </main>

  <script>
    function switchAuthTab(tab) {
      const isLogin = tab === 'login';
      document.getElementById('authPanelLogin').classList.toggle('hidden', !isLogin);
      document.getElementById('authPanelRegister').classList.toggle('hidden', isLogin);

      const btnLogin = document.getElementById('tabBtnLogin');
      const btnReg = document.getElementById('tabBtnRegister');
      if (isLogin) {
        btnLogin.className = 'py-3.5 text-sm font-bold text-[#1E3A5F] bg-white border-b-2 border-[#2563EB] transition';
        btnReg.className = 'py-3.5 text-sm font-semibold text-slate-500 hover:text-[#1E3A5F] transition';
      } else {
        btnReg.className = 'py-3.5 text-sm font-bold text-[#1E3A5F] bg-white border-b-2 border-[#2563EB] transition';
        btnLogin.className = 'py-3.5 text-sm font-semibold text-slate-500 hover:text-[#1E3A5F] transition';
      }
    }

    function togglePass() {
      const inp = document.getElementById('loginPassword');
      inp.type = inp.type === 'password' ? 'text' : 'password';
    }

    function fillDemoAccount(role) {
      switchAuthTab('login');
      const status = document.getElementById('demoStatusText');
      if (role === 'petugas') {
        document.getElementById('loginIdentifier').value = 'PTG-01';
        document.getElementById('loginPassword').value = 'admin123';
        status.textContent = '✓ Kredensial petugas siap';
      } else {
        document.getElementById('loginIdentifier').value = '3578011205900001';
        document.getElementById('loginPassword').value = 'warga123';
        status.textContent = '✓ Kredensial warga siap';
      }
    }
  </script>

<?php else: ?>
  <header class="bg-[#1E3A5F] text-white shadow-sm sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-4 py-3.5 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-lg bg-white/10 border border-white/20 flex items-center justify-center font-extrabold">DK</div>
        <div>
          <h1 class="text-base sm:text-lg font-bold">Sistem Informasi Layanan Dukcapil</h1>
          <p class="text-xs text-slate-300">Dinas Kependudukan dan Pencatatan Sipil</p>
        </div>
      </div>
      <div class="flex items-center gap-3">
        <div class="text-right text-xs bg-white/10 border border-white/15 px-3 py-1.5 rounded-lg">
          <div class="font-bold"><?= htmlspecialchars($user['nama']) ?></div>
          <div class="text-slate-300 uppercase text-[10px]"><?= $user['role'] === 'petugas' ? 'Petugas Verifikator (' . $user['id'] . ')' : 'Pemohon (' . $user['nik'] . ')' ?></div>
        </div>
        <a href="?logout=1" class="px-3.5 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-semibold">Keluar</a>
      </div>
    </div>
  </header>

  <main class="max-w-7xl w-full mx-auto px-4 py-6 space-y-6">
    <?php if ($flash_msg): ?>
      <div class="p-4 rounded-xl border text-sm font-medium <?= $flash_type === 'error' ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>">
        <?= htmlspecialchars($flash_msg) ?>
      </div>
    <?php endif; ?>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
      <h2 class="text-base font-bold text-[#1E3A5F] mb-3">+ Ajukan Permohonan Layanan Baru</h2>
      <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Pemohon</label>
          <select name="nik_pemohon" <?= $user['role'] === 'warga' ? 'disabled' : '' ?> class="w-full px-3 py-2 text-sm rounded-lg border border-slate-300 bg-slate-50">
            <?php
            $q_penduduk = mysqli_query($conn, "SELECT nik, nama_lengkap FROM penduduk ORDER BY nama_lengkap ASC");
            while ($p = mysqli_fetch_assoc($q_penduduk)):
              $sel = ($user['role'] === 'warga' && $user['nik'] === $p['nik']) ? 'selected' : '';
            ?>
              <option value="<?= $p['nik'] ?>" <?= $sel ?>><?= $p['nik'] ?> — <?= htmlspecialchars($p['nama_lengkap']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Jenis Layanan</label>
          <select name="id_layanan" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-300 bg-slate-50">
            <?php
            $q_lyn = mysqli_query($conn, "SELECT * FROM jenis_layanan ORDER BY id_layanan ASC");
            while ($l = mysqli_fetch_assoc($q_lyn)):
            ?>
              <option value="<?= $l['id_layanan'] ?>"><?= htmlspecialchars($l['nama_layanan']) ?> (<?= $l['estimasi_hari'] ?> hari)</option>
            <?php endwhile; ?>
          </select>
        </div>

        <?php if ($user['role'] === 'petugas'): ?>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Petugas Verifikator</label>
          <select name="id_petugas" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-300 bg-slate-50">
            <?php
            $q_ptg_list = mysqli_query($conn, "SELECT * FROM petugas_verifikator ORDER BY id_petugas ASC");
            while ($pt = mysqli_fetch_assoc($q_ptg_list)):
            ?>
              <option value="<?= $pt['id_petugas'] ?>"><?= $pt['id_petugas'] ?> — <?= htmlspecialchars($pt['nama_petugas']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>
        <?php endif; ?>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Berkas Syarat Utama</label>
          <select name="id_berkas" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-300 bg-slate-50">
            <?php
            $q_brk = mysqli_query($conn, "SELECT * FROM berkas_syarat ORDER BY id_berkas ASC");
            while ($b = mysqli_fetch_assoc($q_brk)):
            ?>
              <option value="<?= $b['id_berkas'] ?>"><?= htmlspecialchars($b['nama_berkas']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>

        <div>
          <button type="submit" name="tambah_permohonan" class="w-full py-2 px-4 rounded-lg bg-[#2563EB] hover:bg-blue-700 text-white text-sm font-semibold">
            Simpan Pengajuan
          </button>
        </div>
      </form>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
      <h2 class="text-base font-bold text-[#1E3A5F]">Daftar Permohonan Layanan</h2>
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs sm:text-sm">
          <thead>
            <tr class="bg-[#1E3A5F] text-white">
              <th class="py-2.5 px-3">ID</th>
              <th class="py-2.5 px-3">Pemohon</th>
              <th class="py-2.5 px-3">Layanan</th>
              <th class="py-2.5 px-3">Petugas</th>
              <th class="py-2.5 px-3">Tgl Pengajuan</th>
              <th class="py-2.5 px-3">Status</th>
              <th class="py-2.5 px-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200">
            <?php
            $where_warga = ($user['role'] === 'warga') ? "WHERE p.nik_pemohon = '{$user['nik']}'" : "";
            $sql_prm = "SELECT p.*, pd.nama_lengkap, jl.nama_layanan, pv.nama_petugas
                        FROM permohonan p
                        JOIN penduduk pd ON p.nik_pemohon = pd.nik
                        JOIN jenis_layanan jl ON p.id_layanan = jl.id_layanan
                        JOIN petugas_verifikator pv ON p.id_petugas = pv.id_petugas
                        $where_warga
                        ORDER BY p.tgl_pengajuan DESC";
            $res_prm = mysqli_query($conn, $sql_prm);
            while ($row = mysqli_fetch_assoc($res_prm)):
              $is_ok = $row['status_permohonan'] === 'Disetujui';
            ?>
              <tr class="hover:bg-slate-50">
                <td class="py-2.5 px-3 font-bold text-[#1E3A5F]"><?= $row['id_permohonan'] ?></td>
                <td class="py-2.5 px-3">
                  <div class="font-semibold"><?= htmlspecialchars($row['nama_lengkap']) ?></div>
                  <div class="text-[11px] text-slate-500"><?= $row['nik_pemohon'] ?></div>
                </td>
                <td class="py-2.5 px-3"><?= htmlspecialchars($row['nama_layanan']) ?></td>
                <td class="py-2.5 px-3"><?= htmlspecialchars($row['nama_petugas']) ?></td>
                <td class="py-2.5 px-3 whitespace-nowrap"><?= $row['tgl_pengajuan'] ?></td>
                <td class="py-2.5 px-3">
                  <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $is_ok ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>">
                    <?= htmlspecialchars($row['status_permohonan']) ?>
                  </span>
                </td>
                <td class="py-2.5 px-3 text-right whitespace-nowrap space-x-1">
                  <?php if ($user['role'] === 'petugas'): ?>
                    <?php if (!$is_ok): ?>
                      <form method="POST" class="inline">
                        <input type="hidden" name="id_permohonan" value="<?= $row['id_permohonan'] ?>">
                        <button type="submit" name="setujui_permohonan" class="px-2.5 py-1 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold">
                          Setujui & Terbitkan
                        </button>
                      </form>
                    <?php endif; ?>
                    <form method="POST" class="inline" onsubmit="return confirm('Hapus permohonan <?= $row['id_permohonan'] ?>?')">
                      <input type="hidden" name="id_permohonan" value="<?= $row['id_permohonan'] ?>">
                      <button type="submit" name="hapus_permohonan" class="px-2.5 py-1 rounded bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold">
                        Hapus
                      </button>
                    </form>
                  <?php else: ?>
                    <span class="text-xs text-slate-500"><?= htmlspecialchars($row['catatan_verifikasi']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php if ($user['role'] === 'petugas'): ?>
      <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
        <h2 class="text-base font-bold text-[#1E3A5F]">Daftar Permohonan Layanan dengan Berkas Syarat Belum Lengkap</h2>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
              <tr class="bg-[#1E3A5F] text-white">
                <th class="py-2.5 px-3">ID Permohonan</th>
                <th class="py-2.5 px-3">Nama Pemohon</th>
                <th class="py-2.5 px-3">Jenis Layanan</th>
                <th class="py-2.5 px-3">Tgl Pengajuan</th>
                <th class="py-2.5 px-3">Berkas Belum Lengkap</th>
                <th class="py-2.5 px-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <?php
              $sql_dql1 = "SELECT p.id_permohonan, p.nik_pemohon, pd.nama_lengkap AS nama_pemohon, jl.nama_layanan,
                                  p.tgl_pengajuan, dbp.id_detail_berkas, bs.nama_berkas AS berkas_belum_lengkap
                           FROM permohonan p
                           JOIN penduduk pd ON p.nik_pemohon = pd.nik
                           JOIN jenis_layanan jl ON p.id_layanan = jl.id_layanan
                           LEFT JOIN detail_berkas_permohonan dbp ON p.id_permohonan = dbp.id_permohonan
                           LEFT JOIN berkas_syarat bs ON dbp.id_berkas = bs.id_berkas
                           WHERE dbp.id_detail_berkas IS NULL OR dbp.file_unggah IS NULL
                           ORDER BY p.tgl_pengajuan ASC";
              $res_dql1 = mysqli_query($conn, $sql_dql1);
              while ($r1 = mysqli_fetch_assoc($res_dql1)):
              ?>
                <tr class="hover:bg-amber-50/40">
                  <td class="py-2.5 px-3 font-bold text-[#1E3A5F]"><?= $r1['id_permohonan'] ?></td>
                  <td class="py-2.5 px-3"><?= htmlspecialchars($r1['nama_pemohon']) ?> (<?= $r1['nik_pemohon'] ?>)</td>
                  <td class="py-2.5 px-3"><?= htmlspecialchars($r1['nama_layanan']) ?></td>
                  <td class="py-2.5 px-3"><?= $r1['tgl_pengajuan'] ?></td>
                  <td class="py-2.5 px-3 font-semibold text-rose-700"><?= htmlspecialchars($r1['berkas_belum_lengkap'] ?? 'Belum ada berkas') ?></td>
                  <td class="py-2.5 px-3 text-right">
                    <?php if ($r1['id_detail_berkas']): ?>
                      <form method="POST" class="inline">
                        <input type="hidden" name="id_detail_berkas" value="<?= $r1['id_detail_berkas'] ?>">
                        <input type="hidden" name="id_permohonan" value="<?= $r1['id_permohonan'] ?>">
                        <button type="submit" name="unggah_berkas" class="px-2.5 py-1 rounded bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">
                          Unggah Berkas
                        </button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
        <h2 class="text-base font-bold text-[#1E3A5F]">Rata-Rata Durasi Waktu Penyelesaian Layanan per Petugas Verifikator</h2>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
              <tr class="bg-[#1E3A5F] text-white">
                <th class="py-2.5 px-3">ID Petugas</th>
                <th class="py-2.5 px-3">Nama Petugas Verifikator</th>
                <th class="py-2.5 px-3">NIP</th>
                <th class="py-2.5 px-3 text-center">Permohonan Selesai</th>
                <th class="py-2.5 px-3 text-right">Rata-Rata Durasi (Jam)</th>
                <th class="py-2.5 px-3 text-right">Rata-Rata Durasi (Hari)</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <?php
              $sql_dql2 = "SELECT pv.id_petugas, pv.nama_petugas, pv.nip,
                                  COUNT(p.id_permohonan) AS total_permohonan_selesai,
                                  ROUND(AVG(TIMESTAMPDIFF(HOUR, p.tgl_pengajuan, p.tgl_selesai)), 2) AS rata_rata_durasi_jam,
                                  ROUND(AVG(TIMESTAMPDIFF(HOUR, p.tgl_pengajuan, p.tgl_selesai)) / 24, 2) AS rata_rata_durasi_hari
                           FROM petugas_verifikator pv
                           LEFT JOIN permohonan p ON pv.id_petugas = p.id_petugas AND p.tgl_selesai IS NOT NULL
                           GROUP BY pv.id_petugas, pv.nama_petugas, pv.nip
                           ORDER BY rata_rata_durasi_jam ASC";
              $res_dql2 = mysqli_query($conn, $sql_dql2);
              while ($r2 = mysqli_fetch_assoc($res_dql2)):
              ?>
                <tr class="hover:bg-slate-50">
                  <td class="py-2.5 px-3 font-bold text-[#1E3A5F]"><?= $r2['id_petugas'] ?></td>
                  <td class="py-2.5 px-3 font-semibold"><?= htmlspecialchars($r2['nama_petugas']) ?></td>
                  <td class="py-2.5 px-3 font-mono text-xs text-slate-500"><?= $r2['nip'] ?></td>
                  <td class="py-2.5 px-3 text-center">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold <?= $r2['total_permohonan_selesai'] > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' ?>">
                      <?= $r2['total_permohonan_selesai'] ?> Permohonan
                    </span>
                  </td>
                  <td class="py-2.5 px-3 text-right font-bold text-blue-600">
                    <?= $r2['rata_rata_durasi_jam'] !== null ? $r2['rata_rata_durasi_jam'] . ' Jam' : '-' ?>
                  </td>
                  <td class="py-2.5 px-3 text-right text-slate-700">
                    <?= $r2['rata_rata_durasi_hari'] !== null ? $r2['rata_rata_durasi_hari'] . ' Hari' : 'Belum ada selesai' ?>
                  </td>
                </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>
  </main>
<?php endif; ?>

</body>
</html>