<?php
// 1. Mulai sesi (Wajib ada di baris paling atas sebelum output apa pun)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. CEK SESI: Jika admin belum login, tendang kembali ke login.php
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

// Ambil informasi role dan ID admin yang sedang login
$role_admin = $_SESSION['admin_role'] ?? $_SESSION['role'] ?? 'koordinator'; 
$is_super_admin = (strtolower($role_admin) === 'super_admin' || (isset($_SESSION['username']) && $_SESSION['username'] === 'Bahrodin1'));

// Ambil ID admin yang sedang login dari session
$current_admin_id = $_SESSION['admin_id'] ?? $_SESSION['id'] ?? null;

require_once '../config.php';

// Pastikan kolom database pendukung tersedia
@$conn->query("ALTER TABLE laporan_harian ADD COLUMN IF NOT EXISTS masukan_koordinator TEXT NULL");
@$conn->query("ALTER TABLE laporan_harian ADD COLUMN IF NOT EXISTS admin_id INT(11) NULL");
@$conn->query("ALTER TABLE laporan_harian ADD COLUMN IF NOT EXISTS status_baca_admin TINYINT(1) DEFAULT 1");
@$conn->query("ALTER TABLE laporan_harian ADD COLUMN IF NOT EXISTS status_baca_peserta TINYINT(1) DEFAULT 0");
@$conn->query("ALTER TABLE laporan_harian ADD COLUMN IF NOT EXISTS last_read_admin_count INT DEFAULT 0");
@$conn->query("ALTER TABLE laporan_harian ADD COLUMN IF NOT EXISTS gambar_balasan VARCHAR(255) NULL AFTER foto_bukti");

// HANDLE AJAX: Tandai laporan sudah dibaca oleh admin dan catat jumlah pesan peserta saat ini
if (isset($_GET['mark_read_admin']) && intval($_GET['mark_read_admin']) > 0) {
    $lap_id = intval($_GET['mark_read_admin']);
    
    $q_curr = $conn->prepare("SELECT masukan_koordinator FROM laporan_harian WHERE id = ?");
    $q_curr->bind_param("i", $lap_id);
    $q_curr->execute();
    $res_curr = $q_curr->get_result()->fetch_assoc();
    $q_curr->close();

    $teks_sekarang = $res_curr['masukan_koordinator'] ?? '';
    
    $total_pesan_peserta = 0;
    if (!empty($teks_sekarang)) {
        preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $teks_sekarang, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $sender) {
                if (stripos(trim($sender), 'peserta') !== false) {
                    $total_pesan_peserta++;
                }
            }
        }
    }

    $stmt_mark = $conn->prepare("UPDATE laporan_harian SET status_baca_admin = 1, last_read_admin_count = ? WHERE id = ?");
    $stmt_mark->bind_param("ii", $total_pesan_peserta, $lap_id);
    $stmt_mark->execute();
    $stmt_mark->close();
    exit;
}

// HANDLE AJAX: Ambil data chat terbaru untuk popup detail (Real-time polling chat)
if (isset($_GET['ajax_get_chat']) && intval($_GET['ajax_get_chat']) > 0) {
    $lap_id = intval($_GET['ajax_get_chat']);
    $stmt = $conn->prepare("SELECT masukan_koordinator, gambar_balasan FROM laporan_harian WHERE id = ?");
    $stmt->bind_param("i", $lap_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    header('Content-Type: application/json');
    echo json_encode([
        'masukan_koordinator' => $res['masukan_koordinator'] ?? '',
        'gambar_balasan' => $res['gambar_balasan'] ?? ''
    ]);
    exit;
}

// HANDLE AJAX: Kirim balasan & gambar dari admin via AJAX
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ajax_beri_masukan'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');

    $id = intval($_POST['id']);
    $balasan_baru = trim($_POST['masukan_koordinator']);

    if ($id > 0 && (!empty($balasan_baru) || (isset($_FILES['gambar_balasan']) && $_FILES['gambar_balasan']['error'] == 0))) {
        $q_admin = $conn->prepare("SELECT nama_lengkap FROM admins WHERE id = ?");
        $q_admin->bind_param("i", $current_admin_id);
        $q_admin->execute();
        $res_adm = $q_admin->get_result()->fetch_assoc();
        $nama_admin_ini = $res_adm['nama_lengkap'] ?? 'Koordinator';
        $q_admin->close();

        $upload_dir = "../assets/uploads/laporan/";
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $gambar_balasan_name = null;
        if (isset($_FILES['gambar_balasan']) && $_FILES['gambar_balasan']['error'] == 0) {
            $ext = pathinfo($_FILES['gambar_balasan']['name'], PATHINFO_EXTENSION);
            $gambar_balasan_name = "balasan_" . time() . "_" . uniqid() . "." . $ext;
            move_uploaded_file($_FILES['gambar_balasan']['tmp_name'], $upload_dir . $gambar_balasan_name);
        }

        $q_old = $conn->prepare("SELECT masukan_koordinator, gambar_balasan FROM laporan_harian WHERE id = ?");
        $q_old->bind_param("i", $id);
        $q_old->execute();
        $old_data = $q_old->get_result()->fetch_assoc();
        $q_old->close();

        $timestamp = date('d/m/Y H:i');
        
        $lampiran_tag = $gambar_balasan_name ? "\n[img:$gambar_balasan_name]" : "";
        $format_pesan = "\n[$nama_admin_ini - $timestamp]:\n" . (!empty($balasan_baru) ? $balasan_baru : '(Mengirim Lampiran Gambar)') . $lampiran_tag;
        $pesan_gabungan = (!empty($old_data['masukan_koordinator']) ? $old_data['masukan_koordinator'] : '') . $format_pesan;

        $final_gambar_balasan = $gambar_balasan_name ? $gambar_balasan_name : $old_data['gambar_balasan'];

        $total_pesan_peserta = 0;
        preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $pesan_gabungan, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $sender) {
                if (stripos(trim($sender), 'peserta') !== false) {
                    $total_pesan_peserta++;
                }
            }
        }

        $stmt = $conn->prepare("UPDATE laporan_harian SET masukan_koordinator = ?, gambar_balasan = ?, admin_id = ?, status_baca_peserta = 0, status_baca_admin = 1, last_read_admin_count = ? WHERE id = ?");
        $stmt->bind_param("ssiii", $pesan_gabungan, $final_gambar_balasan, $current_admin_id, $total_pesan_peserta, $id);
        
        if ($stmt->execute()) {
            $stmt->close();
            catatLogAktivitas($conn, "Memberikan balasan pada laporan harian ID: {$id}", "Laporan Harian");
            echo json_encode([
                'status' => 'success', 
                'pesan_baru' => $pesan_gabungan,
                'gambar_baru' => $final_gambar_balasan ? "../assets/uploads/laporan/" . $final_gambar_balasan : ''
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => $stmt->error]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Pesan atau gambar balasan kosong.']);
    }
    exit;
}

// 3. Handle AJAX Request Pencarian / Filter Tabel
if (isset($_GET['ajax_search'])) {
    $keyword = "%" . trim($_GET['ajax_search']) . "%";
    $filter_pekerja = isset($_GET['filter_pekerja']) ? intval($_GET['filter_pekerja']) : 0;

    $query = "SELECT l.*, p.nama_lengkap AS nama_pekerja, p.spesialisasi, pl.nama_pelanggan, a.nama_lengkap AS nama_admin_koordinator 
              FROM laporan_harian l 
              JOIN pekerja p ON l.pekerja_id = p.id 
              LEFT JOIN pelanggan pl ON l.pelanggan_id = pl.id 
              LEFT JOIN admins a ON l.admin_id = a.id 
              WHERE (p.nama_lengkap LIKE ? OR l.kategori_tugas LIKE ? OR l.deskripsi_kegiatan LIKE ?)";

    if ($filter_pekerja > 0) {
        $query .= " AND l.pekerja_id = ?";
        $stmt = $conn->prepare($query . " ORDER BY l.id DESC");
        $stmt->bind_param("sssi", $keyword, $keyword, $keyword, $filter_pekerja);
    } else {
        $stmt = $conn->prepare($query . " ORDER BY l.id DESC");
        $stmt->bind_param("sss", $keyword, $keyword, $keyword);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $no = 1;
        while ($row = $result->fetch_assoc()) {
            $total_pesan_peserta_sekarang = 0;
            if (!empty($row['masukan_koordinator'])) {
                preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $row['masukan_koordinator'], $matches);
                if (!empty($matches[1])) {
                    foreach ($matches[1] as $sender) {
                        if (stripos(trim($sender), 'peserta') !== false) {
                            $total_pesan_peserta_sekarang++;
                        }
                    }
                }
            }
            $last_read_admin_count = intval($row['last_read_admin_count'] ?? 0);
            $jumlah_pesan_baru = $total_pesan_peserta_sekarang - $last_read_admin_count;
            if ($jumlah_pesan_baru < 0) {
                $jumlah_pesan_baru = 0;
            }
            
            echo '<tr class="hover:bg-slate-50/50 transition">';
            echo '<td class="p-4 font-medium text-slate-500">' . $no++ . '</td>';
            echo '<td class="p-4 text-xs text-slate-500 whitespace-nowrap">' . date('d M Y', strtotime($row['tanggal_laporan'])) . '</td>';
            echo '<td class="p-4">';
            echo '<span class="font-bold block text-slate-900">' . htmlspecialchars($row['nama_pekerja']) . '</span>';
            echo '<span class="text-xs text-indigo-600 font-medium">' . htmlspecialchars($row['spesialisasi']) . '</span>';
            echo '</td>';
            echo '<td class="p-4 text-xs text-slate-700">' . (!empty($row['nama_pelanggan']) ? htmlspecialchars($row['nama_pelanggan']) : '<span class="text-slate-400 italic">Umum / Mandiri</span>') . '</td>';
            echo '<td class="p-4 text-xs font-semibold text-slate-800">' . htmlspecialchars($row['kategori_tugas']) . '</td>';
            echo '<td class="p-4 text-xs text-slate-600 max-w-xs">';
            echo '<p>' . htmlspecialchars($row['deskripsi_kegiatan']) . '</p>';
            if (!empty($row['kendala'])) {
                echo '<span class="text-rose-600 block mt-1"><strong>Kendala:</strong> ' . htmlspecialchars($row['kendala']) . '</span>';
            }
            if (!empty($row['masukan_koordinator'])) {
                echo '<span class="text-emerald-600 block mt-1">💬 <strong>Ada Diskusi / Pesan</strong></span>';
            }
            if (!empty($row['latitude']) && !empty($row['longitude'])) {
                echo '<span class="text-indigo-600 block mt-1">📍 <strong>Lokasi:</strong> ' . htmlspecialchars($row['latitude']) . ', ' . htmlspecialchars($row['longitude']) . '</span>';
            }
            echo '</td>';
            echo '<td class="p-4 text-center">';
            if (!empty($row['foto_bukti'])) {
                echo '<a href="../assets/uploads/laporan/' . htmlspecialchars($row['foto_bukti']) . '" target="_blank" class="w-10 h-10 rounded-lg overflow-hidden border border-slate-300 inline-block shadow-xs hover:opacity-80 transition">';
                echo '<img src="../assets/uploads/laporan/' . htmlspecialchars($row['foto_bukti']) . '" class="w-full h-full object-cover">';
                echo '</a>';
            } else {
                echo '<span class="text-xs text-slate-400 italic">-</span>';
            }
            echo '</td>';
            echo '<td class="p-4 text-center space-x-1 whitespace-nowrap">';
            echo '<button onclick=\'bukaDetailModal(' . json_encode($row) . ', this)\' class="relative inline-block bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-semibold px-3 py-1.5 rounded-lg transition cursor-pointer">Detail & Pesan';
            if ($jumlah_pesan_baru > 0) {
                echo '<span class="absolute -top-1.5 -right-1.5 bg-rose-500 text-white text-[9px] px-1.5 py-0.5 rounded-full font-extrabold animate-pulse">' . $jumlah_pesan_baru . '</span>';
            }
            echo '</button> ';
            
            if ($is_super_admin) {
                echo '<button onclick=\'editLaporan(' . json_encode($row) . ')\' class="inline-block bg-amber-50 hover:bg-amber-100 text-amber-700 text-xs font-semibold px-3 py-1.5 rounded-lg transition cursor-pointer">Edit</button> ';
                echo '<a href="laporan_harian.php?hapus=' . $row['id'] . '" onclick="return confirm(\'Yakin ingin menghapus laporan harian ini?\');" class="inline-block bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-semibold px-3 py-1.5 rounded-lg transition">Hapus</a>';
            }
            
            echo '</td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="8" class="p-12 text-center text-slate-400 font-medium">Tidak ada data laporan harian yang ditemukan.</td></tr>';
    }
    exit;
}

$sukses = "";
$error = "";

// Proses Tambah & Edit Form Biasa (Non-Chat)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] != 'beri_masukan') {
    $action = $_POST['action'];
    if ($is_super_admin) {
        $pekerja_id = intval($_POST['pekerja_id']);
        $pelanggan_id = !empty($_POST['pelanggan_id']) ? intval($_POST['pelanggan_id']) : null;
        $tanggal_laporan = trim($_POST['tanggal_laporan']);
        $kategori_tugas = trim($_POST['kategori_tugas']);
        $deskripsi_kegiatan = trim($_POST['deskripsi_kegiatan']);
        $kendala = trim($_POST['kendala']);
        $latitude = !empty($_POST['latitude']) ? trim($_POST['latitude']) : null;
        $longitude = !empty($_POST['longitude']) ? trim($_POST['longitude']) : null;

        $upload_dir = "../assets/uploads/laporan/";
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $foto_bukti_name = $_POST['old_foto'] ?? '';
        $gambar_balasan_name = $_POST['old_gambar_balasan'] ?? '';

        if (isset($_FILES['foto_bukti']) && $_FILES['foto_bukti']['error'] == 0) {
            $ext = pathinfo($_FILES['foto_bukti']['name'], PATHINFO_EXTENSION);
            $foto_bukti_name = "laporan_" . time() . "_" . uniqid() . "." . $ext;
            move_uploaded_file($_FILES['foto_bukti']['tmp_name'], $upload_dir . $foto_bukti_name);
        }

        if (isset($_FILES['gambar_balasan']) && $_FILES['gambar_balasan']['error'] == 0) {
            $ext = pathinfo($_FILES['gambar_balasan']['name'], PATHINFO_EXTENSION);
            $gambar_balasan_name = "balasan_" . time() . "_" . uniqid() . "." . $ext;
            move_uploaded_file($_FILES['gambar_balasan']['tmp_name'], $upload_dir . $gambar_balasan_name);
        }

        if ($action == 'tambah') {
            $stmt = $conn->prepare("INSERT INTO laporan_harian (pekerja_id, pelanggan_id, tanggal_laporan, kategori_tugas, deskripsi_kegiatan, kendala, foto_bukti, gambar_balasan, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iissssssss", $pekerja_id, $pelanggan_id, $tanggal_laporan, $kategori_tugas, $deskripsi_kegiatan, $kendala, $foto_bukti_name, $gambar_balasan_name, $latitude, $longitude);
            if ($stmt->execute()) {
                $stmt->close();
                catatLogAktivitas($conn, "Menambahkan laporan harian baru", "Laporan Harian");
                header("Location: laporan_harian.php?status=sukses_tambah");
                exit;
            } else {
                $error = "Gagal menyimpan laporan.";
            }
            $stmt->close();
        } elseif ($action == 'edit') {
            $id = intval($_POST['id']);
            $stmt = $conn->prepare("UPDATE laporan_harian SET pekerja_id=?, pelanggan_id=?, tanggal_laporan=?, kategori_tugas=?, deskripsi_kegiatan=?, kendala=?, foto_bukti=?, gambar_balasan=?, latitude=?, longitude=? WHERE id=?");
            $stmt->bind_param("iissssssssi", $pekerja_id, $pelanggan_id, $tanggal_laporan, $kategori_tugas, $deskripsi_kegiatan, $kendala, $foto_bukti_name, $gambar_balasan_name, $latitude, $longitude, $id);
            if ($stmt->execute()) {
                $stmt->close();
                catatLogAktivitas($conn, "Memperbarui laporan harian ID: {$id}", "Laporan Harian");
                header("Location: laporan_harian.php?status=sukses_edit");
                exit;
            } else {
                $error = "Gagal memperbarui laporan.";
            }
            $stmt->close();
        }
    }
}

// Tangkap status dari Redirect URL
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'sukses_tambah') {
        $sukses = "Laporan harian berhasil ditambahkan!";
    } elseif ($_GET['status'] == 'sukses_edit') {
        $sukses = "Laporan harian berhasil diperbarui!";
    } elseif ($_GET['status'] == 'sukses_hapus') {
        $sukses = "Laporan harian berhasil dihapus!";
    }
}

// Proses Hapus Data (GET) - Khusus Super Admin
if (isset($_GET['hapus'])) {
    if (!$is_super_admin) {
        header("Location: laporan_harian.php?status=akses_ditolak");
        exit;
    }

    $id_hapus = intval($_GET['hapus']);
    $q_foto = $conn->query("SELECT foto_bukti, gambar_balasan FROM laporan_harian WHERE id = $id_hapus");
    if ($q_foto && $q_foto->num_rows > 0) {
        $row_f = $q_foto->fetch_assoc();
        if (!empty($row_f['foto_bukti']) && file_exists("../assets/uploads/laporan/" . $row_f['foto_bukti'])) {
            unlink("../assets/uploads/laporan/" . $row_f['foto_bukti']);
        }
        if (!empty($row_f['gambar_balasan']) && file_exists("../assets/uploads/laporan/" . $row_f['gambar_balasan'])) {
            unlink("../assets/uploads/laporan/" . $row_f['gambar_balasan']);
        }
    }
    
    if ($conn->query("DELETE FROM laporan_harian WHERE id = $id_hapus")) {
        catatLogAktivitas($conn, "Menghapus laporan harian ID: {$id_hapus}", "Laporan Harian");
    }

    header("Location: laporan_harian.php?status=sukses_hapus");
    exit;
}

require_once 'header.php';

$result_pekerja = $conn->query("SELECT id, nama_lengkap, spesialisasi FROM pekerja ORDER BY nama_lengkap ASC");
$result_pelanggan = $conn->query("SELECT id, nama_pelanggan, layanan_dipilih FROM pelanggan ORDER BY nama_pelanggan ASC");

$result_laporan = $conn->query("SELECT l.*, p.nama_lengkap AS nama_pekerja, p.spesialisasi, pl.nama_pelanggan, a.nama_lengkap AS nama_admin_koordinator 
                                FROM laporan_harian l 
                                JOIN pekerja p ON l.pekerja_id = p.id 
                                LEFT JOIN pelanggan pl ON l.pelanggan_id = pl.id 
                                LEFT JOIN admins a ON l.admin_id = a.id 
                                ORDER BY l.id DESC");
?>

<!-- ================= PEMBUNGKUS UTAMA ================= -->
<div class="md:ml-64 min-h-screen flex flex-col justify-between transition-all duration-300">

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full flex-grow">
        
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
            <div>
                <span class="bg-indigo-50 text-indigo-600 text-xs font-semibold px-3 py-1 rounded-full uppercase tracking-wider">Manajemen Lapangan</span>
                <h1 class="text-2xl sm:text-3xl font-extrabold mt-2 text-slate-900">Kelola Laporan Harian Petugas</h1>
                <p class="text-slate-600 text-sm mt-1">Pantau, evaluasi, dan berikan balasan laporan tugas harian pekerja.</p>
            </div>
            <?php if ($is_super_admin): ?>
                <button onclick="openModal('tambah')" class="bg-indigo-600 hover:bg-indigo-700 text-white font-medium px-5 py-3 rounded-xl text-sm shadow-md transition inline-flex items-center gap-2 cursor-pointer">
                    <span>➕ Tambah Laporan Baru</span>
                </button>
            <?php endif; ?>
        </div>

        <?php if (!empty($sukses)): ?>
            <div id="notifAlert" class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-xl mb-6 text-sm flex justify-between items-center">
                <span>✅ <?= $sukses; ?></span>
                <button onclick="this.parentElement.remove()" class="text-emerald-700 font-bold hover:text-emerald-900">&times;</button>
            </div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="bg-rose-50 border border-rose-200 text-rose-800 p-4 rounded-xl mb-6 text-sm">❌ <?= $error; ?></div>
        <?php endif; ?>

        <!-- Filter & Search Box -->
        <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 mb-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Cari Laporan (Nama / Kegiatan)</label>
                    <input type="text" id="searchKeyword" placeholder="Ketik nama petugas atau aktivitas..." class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Filter Berdasarkan Pekerja</label>
                    <select id="filterPekerja" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="0">-- Semua Petugas --</option>
                        <?php 
                        $result_pekerja->data_seek(0);
                        while ($p = $result_pekerja->fetch_assoc()): ?>
                            <option value="<?= $p['id']; ?>"><?= htmlspecialchars($p['nama_lengkap']); ?> (<?= htmlspecialchars($p['spesialisasi']); ?>)</option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- Tabel Data Laporan Harian -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-100 text-slate-700 text-xs uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="p-4 font-semibold">No</th>
                            <th class="p-4 font-semibold">Tanggal</th>
                            <th class="p-4 font-semibold">Petugas / Spesialisasi</th>
                            <th class="p-4 font-semibold">Pelanggan / Klien</th>
                            <th class="p-4 font-semibold">Kategori Tugas</th>
                            <th class="p-4 font-semibold">Deskripsi & Diskusi</th>
                            <th class="p-4 font-semibold text-center">Foto Bukti</th>
                            <th class="p-4 font-semibold text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody" class="divide-y divide-slate-100 text-sm">
                        <?php if ($result_laporan && $result_laporan->num_rows > 0): ?>
                            <?php $no = 1; while ($row = $result_laporan->fetch_assoc()): 
                                $total_pesan_peserta_sekarang = 0;
                                if (!empty($row['masukan_koordinator'])) {
                                    preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $row['masukan_koordinator'], $matches);
                                    if (!empty($matches[1])) {
                                        foreach ($matches[1] as $sender) {
                                            if (stripos(trim($sender), 'peserta') !== false) {
                                                $total_pesan_peserta_sekarang++;
                                            }
                                        }
                                    }
                                }
                                $last_read_admin_count = intval($row['last_read_admin_count'] ?? 0);
                                $jumlah_pesan_baru = $total_pesan_peserta_sekarang - $last_read_admin_count;
                                if ($jumlah_pesan_baru < 0) {
                                    $jumlah_pesan_baru = 0;
                                }
                            ?>
                                <tr class="hover:bg-slate-50/50 transition">
                                    <td class="p-4 font-medium text-slate-500"><?= $no++; ?></td>
                                    <td class="p-4 text-xs text-slate-500 whitespace-nowrap"><?= date('d M Y', strtotime($row['tanggal_laporan'])); ?></td>
                                    <td class="p-4">
                                        <span class="font-bold block text-slate-900"><?= htmlspecialchars($row['nama_pekerja']); ?></span>
                                        <span class="text-xs text-indigo-600 font-medium"><?= htmlspecialchars($row['spesialisasi']); ?></span>
                                    </td>
                                    <td class="p-4 text-xs text-slate-700"><?= !empty($row['nama_pelanggan']) ? htmlspecialchars($row['nama_pelanggan']) : '<span class="text-slate-400 italic">Umum / Mandiri</span>'; ?></td>
                                    <td class="p-4 text-xs font-semibold text-slate-800"><?= htmlspecialchars($row['kategori_tugas']); ?></td>
                                    <td class="p-4 text-xs text-slate-600 max-w-xs">
                                        <p><?= htmlspecialchars($row['deskripsi_kegiatan']); ?></p>
                                        <?php if (!empty($row['kendala'])): ?>
                                            <span class="text-rose-600 block mt-1"><strong>Kendala:</strong> <?= htmlspecialchars($row['kendala']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($row['masukan_koordinator'])): ?>
                                            <span class="text-emerald-600 block mt-1">💬 <strong>Ada Diskusi / Pesan</strong></span>
                                        <?php endif; ?>
                                        <?php if (!empty($row['latitude']) && !empty($row['longitude'])): ?>
                                            <span class="text-indigo-600 block mt-1">📍 <strong>Lokasi:</strong> <?= htmlspecialchars($row['latitude']); ?>, <?= htmlspecialchars($row['longitude']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-center">
                                        <?php if (!empty($row['foto_bukti'])): ?>
                                            <a href="../assets/uploads/laporan/<?= htmlspecialchars($row['foto_bukti']); ?>" target="_blank" class="w-10 h-10 rounded-lg overflow-hidden border border-slate-300 inline-block shadow-xs hover:opacity-80 transition">
                                                <img src="../assets/uploads/laporan/<?= htmlspecialchars($row['foto_bukti']); ?>" class="w-full h-full object-cover">
                                            </a>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-400 italic">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-center space-x-1 whitespace-nowrap">
                                        <button onclick='bukaDetailModal(<?= json_encode($row); ?>, this)' class="relative inline-block bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-semibold px-3 py-1.5 rounded-lg transition cursor-pointer">
                                            Detail & Pesan
                                            <?php if ($jumlah_pesan_baru > 0): ?>
                                                <span class="absolute -top-1.5 -right-1.5 bg-rose-500 text-white text-[9px] px-1.5 py-0.5 rounded-full font-extrabold animate-pulse"><?= $jumlah_pesan_baru; ?></span>
                                            <?php endif; ?>
                                        </button>
                                        
                                        <?php if ($is_super_admin): ?>
                                            <button onclick='editLaporan(<?= json_encode($row); ?>)' class="inline-block bg-amber-50 hover:bg-amber-100 text-amber-700 text-xs font-semibold px-3 py-1.5 rounded-lg transition cursor-pointer">Edit</button>
                                            <a href="laporan_harian.php?hapus=<?= $row['id']; ?>" onclick="return confirm('Yakin ingin menghapus laporan harian ini?');" class="inline-block bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-semibold px-3 py-1.5 rounded-lg transition">Hapus</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="8" class="p-12 text-center text-slate-400 font-medium">Belum ada data laporan harian.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>

    <?php require_once 'footer.php'; ?>

</div>

<?php if ($is_super_admin): ?>
<!-- MODAL TAMBAH / EDIT -->
<div id="laporanModal" class="fixed inset-0 z-50 hidden bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl overflow-hidden max-h-[90vh] flex flex-col" onclick="event.stopPropagation()">
        <div class="bg-indigo-600 px-6 py-4 flex justify-between items-center text-white shrink-0">
            <h3 id="modalTitle" class="font-bold text-lg">Tambah Laporan Harian</h3>
            <button onclick="closeModal()" class="text-white text-xl font-bold cursor-pointer">&times;</button>
        </div>
        <form action="" method="POST" enctype="multipart/form-data" class="p-6 space-y-4 overflow-y-auto flex-grow">
            <input type="hidden" name="action" id="formAction" value="tambah">
            <input type="hidden" name="id" id="formId">
            <input type="hidden" name="old_foto" id="formOldFoto">
            <input type="hidden" name="old_gambar_balasan" id="formOldGambarBalasan">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Petugas / Pekerja *</label>
                <select name="pekerja_id" id="pekerjaId" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm">
                    <option value="">-- Pilih Pekerja --</option>
                    <?php 
                    $result_pekerja->data_seek(0);
                    while ($p = $result_pekerja->fetch_assoc()): ?>
                        <option value="<?= $p['id']; ?>"><?= htmlspecialchars($p['nama_lengkap']); ?> (<?= htmlspecialchars($p['spesialisasi']); ?>)</option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Pelanggan / Klien (Opsional)</label>
                <select name="pelanggan_id" id="pelangganId" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm">
                    <option value="">-- Tanpa Klien / Umum --</option>
                    <?php 
                    $result_pelanggan->data_seek(0);
                    while ($pl = $result_pelanggan->fetch_assoc()): ?>
                        <option value="<?= $pl['id']; ?>"><?= htmlspecialchars($pl['nama_pelanggan']); ?> (<?= htmlspecialchars($pl['layanan_dipilih']); ?>)</option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Laporan *</label>
                    <input type="date" name="tanggal_laporan" id="tanggalLaporan" value="<?= date('Y-m-d'); ?>" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori Tugas *</label>
                    <input type="text" name="kategori_tugas" id="kategoriTugas" placeholder="Contoh: Caregiver Lansia" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi Kegiatan *</label>
                <textarea name="deskripsi_kegiatan" id="deskripsiKegiatan" rows="3" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm"></textarea>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Kendala / Catatan Khusus</label>
                <textarea name="kendala" id="kendala" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-4 py-2.5 text-sm"></textarea>
            </div>

            <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-3">
                <div class="flex justify-between items-center">
                    <label class="block text-xs font-semibold text-slate-700">Koordinat Lokasi (Latitude & Longitude)</label>
                    <button type="button" onclick="ambilLokasiGPS()" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-600 text-xs font-semibold px-3 py-1.5 rounded-lg transition inline-flex items-center gap-1 cursor-pointer">
                        <span>📍 Ambil Lokasi Saat Ini</span>
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><input type="text" name="latitude" id="latitude" placeholder="Latitude" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs"></div>
                    <div><input type="text" name="longitude" id="longitude" placeholder="Longitude" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs"></div>
                </div>
                <p id="lokasiStatus" class="text-[11px] text-slate-500 italic"></p>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Foto Bukti Dokumentasi</label>
                <input type="file" name="foto_bukti" accept="image/*" class="w-full text-xs text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-indigo-600 file:text-white cursor-pointer">
            </div>

            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-3 rounded-xl transition text-sm cursor-pointer shrink-0">Simpan Laporan</button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- MODAL DETAIL, PETA & DISKUSI BALASAN (CHAT BUBBLE DENGAN GAMBAR DI DALAMNYA) -->
<div id="detailModal" class="fixed inset-0 z-50 hidden bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[90vh]" onclick="event.stopPropagation()">
        <div class="bg-indigo-600 px-6 py-4 flex justify-between items-center text-white shrink-0">
            <h3 class="font-bold text-base">Detail Laporan & Diskusi</h3>
            <button onclick="tutupDetailModal()" class="text-white text-xl font-bold cursor-pointer">&times;</button>
        </div>
        <div class="p-6 overflow-y-auto space-y-4 text-xs text-slate-700 flex-grow">
            <div class="grid grid-cols-2 gap-4 bg-slate-50 p-4 rounded-2xl border border-slate-200">
                <div>
                    <p class="font-semibold text-slate-400 uppercase">Petugas</p>
                    <p id="modalDetailPetugas" class="font-bold text-slate-900 mt-0.5 text-sm">-</p>
                </div>
                <div>
                    <p class="font-semibold text-slate-400 uppercase">Tanggal & Kategori</p>
                    <p id="modalDetailTanggalKategori" class="font-medium text-emerald-600 mt-0.5 text-sm">-</p>
                </div>
            </div>

            <div>
                <p class="font-semibold text-slate-400 uppercase tracking-wider mb-1">Deskripsi Kegiatan</p>
                <div id="modalDetailDeskripsi" class="bg-slate-50 p-3 rounded-xl border border-slate-200 text-slate-800 whitespace-pre-line">-</div>
            </div>

            <div>
                <p class="font-semibold text-slate-400 uppercase tracking-wider mb-1">Kendala / Catatan Petugas</p>
                <div id="modalDetailKendala" class="bg-slate-50 p-3 rounded-xl border border-slate-200 text-slate-800 whitespace-pre-line">-</div>
            </div>

            <!-- Riwayat Diskusi / Balasan (Model Chat Bubble WA dengan Gambar di Dalamnya) -->
            <div>
                <p class="font-semibold text-slate-400 uppercase tracking-wider mb-2">Riwayat Balasan / Diskusi (Chat)</p>
                <div id="modalDetailRiwayatMasukan" class="bg-slate-100 p-4 rounded-2xl border border-slate-200 max-h-72 overflow-y-auto space-y-3">
                    <p class="italic text-slate-400 text-center py-2">Belum ada balasan atau diskusi.</p>
                </div>
            </div>

            <!-- Form Beri Balasan Baru via AJAX (Dilengkapi Tombol Kamera / File Gambar) -->
            <div class="space-y-2 bg-indigo-50/50 p-4 rounded-2xl border border-indigo-100">
                <input type="hidden" id="modalDetailId">
                <label class="block font-bold text-indigo-900">💬 Kirim Balasan / Arahan Baru:</label>
                <textarea id="inputMasukanKoordinator" rows="2" placeholder="Tuliskan balasan, evaluasi, atau arahan..." class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-indigo-500"></textarea>
                
                <div class="flex flex-col sm:flex-row items-center justify-between gap-2 pt-1">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Kirim Gambar (Galeri / Kamera):</label>
                        <input type="file" id="inputGambarBalasan" accept="image/*" capture="environment" class="w-full text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:bg-sky-600 file:text-white cursor-pointer">
                    </div>
                    <button type="button" onclick="kirimBalasanAdminAjax()" class="w-full sm:w-auto bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-5 py-2.5 rounded-xl text-xs transition cursor-pointer">Kirim Pesan 💬</button>
                </div>
            </div>

            <div>
                <p class="font-semibold text-slate-400 uppercase tracking-wider mb-1">Titik Lokasi (Google Maps)</p>
                <div class="w-full h-48 rounded-2xl overflow-hidden border border-slate-300 shadow-inner bg-slate-100 flex items-center justify-center">
                    <iframe id="googleMapFrame" class="w-full h-full border-0 hidden" loading="lazy" allowfullscreen></iframe>
                    <p id="noMapText" class="text-slate-400 italic text-xs hidden">Koordinat lokasi tidak disertakan pada laporan ini.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const modal = document.getElementById('laporanModal');
    const modalTitle = document.getElementById('modalTitle');
    const formAction = document.getElementById('formAction');
    const formId = document.getElementById('formId');
    const formOldFoto = document.getElementById('formOldFoto');
    const formOldGambarBalasan = document.getElementById('formOldGambarBalasan');
    const pekerjaId = document.getElementById('pekerjaId');
    const pelangganId = document.getElementById('pelangganId');
    const tanggalLaporan = document.getElementById('tanggalLaporan');
    const kategoriTugas = document.getElementById('kategoriTugas');
    const deskripsiKegiatan = document.getElementById('deskripsiKegiatan');
    const kendala = document.getElementById('kendala');
    const latitudeInput = document.getElementById('latitude');
    const longitudeInput = document.getElementById('longitude');
    const lokasiStatus = document.getElementById('lokasiStatus');

    function openModal(mode) {
        if (mode === 'tambah') {
            modalTitle.textContent = 'Tambah Laporan Harian';
            formAction.value = 'tambah';
            formId.value = '';
            formOldFoto.value = '';
            formOldGambarBalasan.value = '';
            pekerjaId.value = '';
            pelangganId.value = '';
            tanggalLaporan.value = '<?= date('Y-m-d'); ?>';
            kategoriTugas.value = '';
            deskripsiKegiatan.value = '';
            kendala.value = '';
            latitudeInput.value = '';
            longitudeInput.value = '';
            lokasiStatus.textContent = '';
        }
        if (modal) modal.classList.remove('hidden');
    }

    function closeModal() {
        if (modal) modal.classList.add('hidden');
    }

    function editLaporan(data) {
        modalTitle.textContent = 'Edit Laporan Harian';
        formAction.value = 'edit';
        formId.value = data.id;
        formOldFoto.value = data.foto_bukti || '';
        formOldGambarBalasan.value = data.gambar_balasan || '';
        pekerjaId.value = data.pekerja_id;
        pelangganId.value = data.pelanggan_id || '';
        tanggalLaporan.value = data.tanggal_laporan;
        kategoriTugas.value = data.kategori_tugas;
        deskripsiKegiatan.value = data.deskripsi_kegiatan;
        kendala.value = data.kendala || '';
        latitudeInput.value = data.latitude || '';
        longitudeInput.value = data.longitude || '';
        lokasiStatus.textContent = '';
        if (modal) modal.classList.remove('hidden');
    }

    const detailModal = document.getElementById('detailModal');
    const modalDetailId = document.getElementById('modalDetailId');
    const modalDetailPetugas = document.getElementById('modalDetailPetugas');
    const modalDetailTanggalKategori = document.getElementById('modalDetailTanggalKategori');
    const modalDetailDeskripsi = document.getElementById('modalDetailDeskripsi');
    const modalDetailKendala = document.getElementById('modalDetailKendala');
    const modalDetailRiwayatMasukan = document.getElementById('modalDetailRiwayatMasukan');
    const inputMasukanKoordinator = document.getElementById('inputMasukanKoordinator');
    const inputGambarBalasan = document.getElementById('inputGambarBalasan');
    const googleMapFrame = document.getElementById('googleMapFrame');
    const noMapText = document.getElementById('noMapText');

    let chatInterval = null;

    // Fungsi untuk merender chat dan memastikan teks/kode panjang dibungkus dengan benar dan aman
    function renderChatRiwayat(rawText) {
        const container = modalDetailRiwayatMasukan;
        container.innerHTML = '';

        if (!rawText || rawText.trim() === '') {
            container.innerHTML = '<p class="italic text-slate-400 text-center py-2">Belum ada balasan atau diskusi.</p>';
            return;
        }

        const parts = rawText.split(/\n(?=\[.*? - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:)/g);

        parts.forEach(part => {
            if (!part.trim()) return;

            const match = part.match(/\[(.*?) - (.*?)\]:\n([\s\S]*)/);
            if (match) {
                const senderInfo = match[1].trim(); 
                const timestamp = match[2].trim();  
                let messageContent = match[3].trim();    

                const isPeserta = senderInfo.toLowerCase().includes('peserta');

                const bubbleWrapper = document.createElement('div');
                bubbleWrapper.className = `flex flex-col ${isPeserta ? 'items-start' : 'items-end'} mb-3`;

                const infoLabel = document.createElement('span');
                infoLabel.className = 'text-[10px] text-slate-400 mb-0.5 px-1';
                infoLabel.textContent = `${senderInfo} • ${timestamp}`;

                // Penambahan kelas whitespace-pre-wrap dan break-words agar teks/kode panjang otomatis turun ke bawah dan tidak berantakan
                const bubble = document.createElement('div');
                bubble.className = `max-w-[90%] sm:max-w-[85%] px-3.5 py-2.5 rounded-2xl text-xs whitespace-pre-wrap break-words leading-relaxed shadow-xs ${
                    !isPeserta 
                        ? 'bg-indigo-600 text-white rounded-br-xs' 
                        : 'bg-white border border-slate-200 text-slate-800 rounded-bl-xs'
                }`;

                // Cek apakah ada tag gambar terlampir di dalam pesan
                const imgMatch = messageContent.match(/\[img:(.*?)\]/);
                if (imgMatch) {
                    const imgFilename = imgMatch[1];
                    const cleanText = messageContent.replace(/\[img:.*?\]/g, '').trim();

                    if (cleanText) {
                        const textNode = document.createElement('div');
                        textNode.textContent = cleanText; // Menggunakan textContent agar kode panjang tidak merusak HTML
                        bubble.appendChild(textNode);
                    }

                    const imgAnchor = document.createElement('a');
                    imgAnchor.href = `../assets/uploads/laporan/${imgFilename}`;
                    imgAnchor.target = '_blank';
                    imgAnchor.className = 'block mt-2 rounded-xl overflow-hidden border border-white/20 max-w-[200px] shadow-xs';

                    const imgEl = document.createElement('img');
                    imgEl.src = `../assets/uploads/laporan/${imgFilename}`;
                    imgEl.className = 'w-full h-auto object-cover hover:scale-105 transition';

                    imgAnchor.appendChild(imgEl);
                    bubble.appendChild(imgAnchor);
                } else {
                    bubble.textContent = messageContent; // Mencegah eksekusi tag script/HTML berbahaya dan menjaga format kode/teks biasa
                }

                bubbleWrapper.appendChild(infoLabel);
                bubbleWrapper.appendChild(bubble);
                container.appendChild(bubbleWrapper);
            } else {
                const p = document.createElement('p');
                p.className = 'text-slate-600 bg-white p-2.5 rounded-xl border border-slate-200 text-xs whitespace-pre-wrap break-words';
                p.textContent = part;
                container.appendChild(p);
            }
        });

        container.scrollTop = container.scrollHeight;
    }

    function bukaDetailModal(data, btnElement) {
        modalDetailId.value = data.id;
        modalDetailPetugas.textContent = data.nama_pekerja + ' (' + data.spesialisasi + ')';
        modalDetailTanggalKategori.textContent = data.tanggal_laporan + ' - ' + data.kategori_tugas;
        modalDetailDeskripsi.textContent = data.deskripsi_kegiatan || '-';
        modalDetailKendala.textContent = data.kendala ? data.kendala : 'Tidak ada kendala.';
        inputMasukanKoordinator.value = '';
        inputGambarBalasan.value = '';
        
        renderChatRiwayat(data.masukan_koordinator);

        if (data.latitude && data.longitude) {
            googleMapFrame.src = `https://maps.google.com/maps?q=${data.latitude},${data.longitude}&z=15&output=embed`;
            googleMapFrame.classList.remove('hidden');
            noMapText.classList.add('hidden');
        } else {
            googleMapFrame.src = '';
            googleMapFrame.classList.add('hidden');
            noMapText.classList.remove('hidden');
        }

        fetch(`laporan_harian.php?mark_read_admin=${data.id}`)
            .then(() => {
                if (btnElement) {
                    const badge = btnElement.querySelector('span');
                    if (badge) badge.remove();
                }
            });

        if (detailModal) detailModal.classList.remove('hidden');

        if (chatInterval) clearInterval(chatInterval);
        chatInterval = setInterval(() => {
            fetch(`laporan_harian.php?ajax_get_chat=${data.id}`)
                .then(res => res.json())
                .then(resData => {
                    renderChatRiwayat(resData.masukan_koordinator);
                })
                .catch(err => console.error("Gagal sinkronisasi chat:", err));
        }, 3000);
    }

    function kirimBalasanAdminAjax() {
        const laporanId = modalDetailId.value;
        const isiPesan = inputMasukanKoordinator.value.trim();
        const fileGambar = inputGambarBalasan.files[0];

        if (!laporanId) {
            alert("ID Laporan tidak ditemukan!");
            return;
        }

        if (!isiPesan && !fileGambar) {
            alert("Tuliskan pesan balasan atau pilih/jepret gambar terlebih dahulu!");
            return;
        }

        const formData = new FormData();
        formData.append('ajax_beri_masukan', '1');
        formData.append('id', laporanId);
        formData.append('masukan_koordinator', isiPesan);
        if (fileGambar) {
            formData.append('gambar_balasan', fileGambar);
        }

        fetch('laporan_harian.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(response => {
            if (response.status === 'success') {
                renderChatRiwayat(response.pesan_baru); 
                inputMasukanKoordinator.value = ''; 
                inputGambarBalasan.value = '';
            } else {
                alert("Gagal mengirim balasan: " + (response.message || 'Kesalahan server.'));
            }
        })
        .catch(err => {
            console.error(err);
            alert("Terjadi kesalahan koneksi saat mengirim balasan.");
        });
    }

    function tutupDetailModal() {
        if (chatInterval) clearInterval(chatInterval); 
        if (googleMapFrame) googleMapFrame.src = '';
        if (detailModal) detailModal.classList.add('hidden');
        fetchLaporan();
    }

    function ambilLokasiGPS() {
        if (!navigator.geolocation) {
            lokasiStatus.textContent = "❌ Browser Anda tidak Mendukung Geolocation.";
            return;
        }
        lokasiStatus.textContent = "⏳ Sedang mendeteksi posisi GPS...";
        navigator.geolocation.getCurrentPosition(
            (position) => {
                latitudeInput.value = position.coords.latitude;
                longitudeInput.value = position.coords.longitude;
                lokasiStatus.textContent = "✅ Berhasil mendapatkan koordinat lokasi!";
            },
            (error) => {
                lokasiStatus.textContent = "❌ Gagal mendeteksi lokasi.";
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
        );
    }

    function autoRefreshAdminTable() {
        const detailModal = document.getElementById('detailModal');
        if (detailModal && !detailModal.classList.contains('hidden')) {
            return; 
        }
        fetchLaporan();
    }

    setInterval(autoRefreshAdminTable, 5000);

    const searchInput = document.getElementById('searchKeyword');
    const filterSelect = document.getElementById('filterPekerja');
    const tableBody = document.getElementById('tableBody');

    function fetchLaporan() {
        if (!searchInput || !filterSelect || !tableBody) return;
        const query = searchInput.value;
        const pekerjaIdFilter = filterSelect.value;
        fetch(`laporan_harian.php?ajax_search=${encodeURIComponent(query)}&filter_pekerja=${pekerjaIdFilter}`)
            .then(response => response.text())
            .then(html => { 
                if (tableBody.innerHTML.trim() !== html.trim()) {
                    tableBody.innerHTML = html; 
                }
            });
    }

    // Fungsi untuk merender chat dan memastikan tag HTML/kode aman serta terbungkus rapi
    function renderChatRiwayat(rawText) {
        const container = modalDetailRiwayatMasukan;
        container.innerHTML = '';

        if (!rawText || rawText.trim() === '') {
            container.innerHTML = '<p class="italic text-slate-400 text-center py-2">Belum ada balasan atau diskusi.</p>';
            return;
        }

        const parts = rawText.split(/\n(?=\[.*? - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:)/g);

        parts.forEach(part => {
            if (!part.trim()) return;

            const match = part.match(/\[(.*?) - (.*?)\]:\n([\s\S]*)/);
            if (match) {
                const senderInfo = match[1].trim(); 
                const timestamp = match[2].trim();  
                let messageContent = match[3].trim();    

                const isPeserta = senderInfo.toLowerCase().includes('peserta');

                const bubbleWrapper = document.createElement('div');
                bubbleWrapper.className = `flex flex-col ${isPeserta ? 'items-start' : 'items-end'} mb-3`;

                const infoLabel = document.createElement('span');
                infoLabel.className = 'text-[10px] text-slate-400 mb-0.5 px-1';
                infoLabel.textContent = `${senderInfo} • ${timestamp}`;

                const bubble = document.createElement('div');
                bubble.className = `max-w-[90%] sm:max-w-[85%] px-3.5 py-2.5 rounded-2xl text-xs whitespace-pre-wrap break-words leading-relaxed shadow-xs ${
                    !isPeserta 
                        ? 'bg-indigo-600 text-white rounded-br-xs' 
                        : 'bg-white border border-slate-200 text-slate-800 rounded-bl-xs'
                }`;

                const imgMatch = messageContent.match(/\[img:(.*?)\]/);
                if (imgMatch) {
                    const imgFilename = imgMatch[1];
                    const cleanText = messageContent.replace(/\[img:.*?\]/g, '').trim();

                    if (cleanText) {
                        const textNode = document.createElement('div');
                        // Menggunakan fungsi escape HTML agar kode/tag tidak merusak layout
                        textNode.innerHTML = escapeHtml(cleanText); 
                        bubble.appendChild(textNode);
                    }

                    const imgAnchor = document.createElement('a');
                    imgAnchor.href = `../assets/uploads/laporan/${imgFilename}`;
                    imgAnchor.target = '_blank';
                    imgAnchor.className = 'block mt-2 rounded-xl overflow-hidden border border-white/20 max-w-[200px] shadow-xs';

                    const imgEl = document.createElement('img');
                    imgEl.src = `../assets/uploads/laporan/${imgFilename}`;
                    imgEl.className = 'w-full h-auto object-cover hover:scale-105 transition';

                    imgAnchor.appendChild(imgEl);
                    bubble.appendChild(imgAnchor);
                } else {
                    // Menggunakan fungsi escape HTML untuk pesan teks biasa yang mengandung tag HTML
                    bubble.innerHTML = escapeHtml(messageContent);
                }

                bubbleWrapper.appendChild(infoLabel);
                bubbleWrapper.appendChild(bubble);
                container.appendChild(bubbleWrapper);
            } else {
                const p = document.createElement('p');
                p.className = 'text-slate-600 bg-white p-2.5 rounded-xl border border-slate-200 text-xs whitespace-pre-wrap break-words';
                p.innerHTML = escapeHtml(part);
                container.appendChild(p);
            }
        });

        container.scrollTop = container.scrollHeight;
    }

    // Helper function untuk mengamankan karakter khusus HTML agar tampil sebagai teks biasa (mencegah rusak layout)
    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    if (searchInput) searchInput.addEventListener('input', fetchLaporan);
    if (filterSelect) filterSelect.addEventListener('change', fetchLaporan);
</script>