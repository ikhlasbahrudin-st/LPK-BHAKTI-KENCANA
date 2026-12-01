<?php
// 1. Mulai sesi (Wajib ada di baris paling atas sebelum output apa pun)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. CEK SESI: Jika peserta belum login, tendang kembali ke login-peserta.php
$peserta_id = $_SESSION['peserta_id'] ?? null;

if (!$peserta_id) {
    header("Location: login-peserta.php");
    exit;
}

require_once 'config.php';

// Pastikan kolom gambar_balasan tersedia di database
@$conn->query("ALTER TABLE laporan_harian ADD COLUMN IF NOT EXISTS gambar_balasan VARCHAR(255) NULL AFTER foto_bukti");

// HANDLE AJAX: Tandai pesan sebagai sudah dibaca dan catat total pesan koordinator saat ini
if (isset($_GET['mark_read']) && intval($_GET['mark_read']) > 0) {
    $lap_id = intval($_GET['mark_read']);
    
    $q_curr = $conn->prepare("SELECT masukan_koordinator FROM laporan_harian WHERE id = ?");
    $q_curr->bind_param("i", $lap_id);
    $q_curr->execute();
    $res_curr = $q_curr->get_result()->fetch_assoc();
    $q_curr->close();

    $teks_sekarang = $res_curr['masukan_koordinator'] ?? '';
    
    $total_pesan_koordinator = 0;
    if (!empty($teks_sekarang)) {
        preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $teks_sekarang, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $sender) {
                if (stripos(trim($sender), 'peserta') === false) {
                    $total_pesan_koordinator++;
                }
            }
        }
    }

    $stmt_mark = $conn->prepare("UPDATE laporan_harian SET status_baca_peserta = 1, last_read_count = ? WHERE id = ?");
    $stmt_mark->bind_param("ii", $total_pesan_koordinator, $lap_id);
    $stmt_mark->execute();
    $stmt_mark->close();
    exit;
}

// HANDLE AJAX: Kirim balasan teks & gambar dari peserta ke koordinator
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['kirim_pesan_peserta'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');

    $laporan_id = intval($_POST['laporan_id']);
    $pesan_baru = trim($_POST['isi_pesan']);

    if ($laporan_id > 0 && (!empty($pesan_baru) || (isset($_FILES['gambar_balasan']) && $_FILES['gambar_balasan']['error'] == 0))) {
        
        $upload_dir = "assets/uploads/laporan/";
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $gambar_balasan_name = null;
        if (isset($_FILES['gambar_balasan']) && $_FILES['gambar_balasan']['error'] == 0) {
            $ext = pathinfo($_FILES['gambar_balasan']['name'], PATHINFO_EXTENSION);
            $gambar_balasan_name = "balasan_peserta_" . time() . "_" . uniqid() . "." . $ext;
            move_uploaded_file($_FILES['gambar_balasan']['tmp_name'], $upload_dir . $gambar_balasan_name);
        }

        $q_old = $conn->prepare("SELECT masukan_koordinator, gambar_balasan FROM laporan_harian WHERE id = ?");
        $q_old->bind_param("i", $laporan_id);
        $q_old->execute();
        $res_old = $q_old->get_result()->fetch_assoc();
        $q_old->close();

        $timestamp = date('d/m/Y H:i');
        
        // Sisipkan tag [img:nama_file.jpg] agar gambar tampil langsung di dalam chat bubble
        $lampiran_tag = $gambar_balasan_name ? "\n[img:$gambar_balasan_name]" : "";
        $format_pesan = "\n[Peserta - $timestamp]:\n" . (!empty($pesan_baru) ? $pesan_baru : '(Mengirim Lampiran Gambar)') . $lampiran_tag;
        $pesan_gabungan = (isset($res_old['masukan_koordinator']) ? $res_old['masukan_koordinator'] : '') . $format_pesan;

        $final_gambar_balasan = $gambar_balasan_name ? $gambar_balasan_name : $res_old['gambar_balasan'];

        $total_pesan_koordinator = 0;
        preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $pesan_gabungan, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $sender) {
                if (stripos(trim($sender), 'peserta') === false) {
                    $total_pesan_koordinator++;
                }
            }
        }

        $stmt_up = $conn->prepare("UPDATE laporan_harian SET masukan_koordinator = ?, gambar_balasan = ?, status_baca_admin = 0, status_baca_peserta = 1, last_read_count = ? WHERE id = ?");
        $stmt_up->bind_param("ssii", $pesan_gabungan, $final_gambar_balasan, $total_pesan_koordinator, $laporan_id);
        
        if ($stmt_up->execute()) {
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => $stmt_up->error]);
        }
        $stmt_up->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'ID Laporan atau Pesan/Gambar kosong.']);
    }
    exit;
}

include 'header.php';

$sukses = "";
$error = "";

// 1. Ambil status terbaru peserta dari tabel pendaftaran
$stmt_status = $conn->prepare("SELECT status, nama_lengkap FROM pendaftaran WHERE id = ?");
$stmt_status->bind_param("i", $peserta_id);
$stmt_status->execute();
$data_peserta = $stmt_status->get_result()->fetch_assoc();
$stmt_status->close();

$status_peserta = $data_peserta['status'] ?? 'Diperiksa';

// 2. Cek apakah peserta yang sedang login sudah terdaftar di tabel `pekerja` dan ambil data spesialisasi
$pekerja_id = null;
$spesialisasi_pekerja = "";
$stmt_pekerja = $conn->prepare("SELECT id, spesialisasi FROM pekerja WHERE pendaftaran_id = ? OR id = ? LIMIT 1");
$stmt_pekerja->bind_param("ii", $peserta_id, $peserta_id);
$stmt_pekerja->execute();
$res_pekerja = $stmt_pekerja->get_result();
if ($res_pekerja->num_rows > 0) {
    $row_pekerja = $res_pekerja->fetch_assoc();
    $pekerja_id = $row_pekerja['id'];
    $spesialisasi_pekerja = $row_pekerja['spesialisasi'] ?? '';
}
$stmt_pekerja->close();

// Tangkap notifikasi sukses dari URL redirect
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'sukses') {
        $sukses = "Laporan harian berhasil dikirim!";
    } elseif ($_GET['status'] == 'update_sukses') {
        $sukses = "Laporan harian berhasil diperbarui!";
    }
}

// Tangani Proses Simpan (Insert) atau Update (Edit) via Modal Pop-up
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan_laporan'])) {
    if (strtolower($status_peserta) === 'diperiksa') {
        $error = "Akun Anda masih dalam status 'Diperiksa'. Anda belum dapat mengunggah/mengedit laporan.";
    } elseif (!$pekerja_id) {
        $error = "Data Anda belum terdaftar di data pekerja/penempatan.";
    } else {
        $pelanggan_id         = !empty($_POST['pelanggan_id']) ? trim($_POST['pelanggan_id']) : 1;
        $tanggal_laporan    = trim($_POST['tanggal_laporan']);
        $kategori_tugas     = !empty($_POST['kategori_tugas']) ? trim($_POST['kategori_tugas']) : $spesialisasi_pekerja; 
        $deskripsi_kegiatan = trim($_POST['deskripsi_kegiatan']);
        $kendala            = trim($_POST['kendala']);
        $latitude           = !empty($_POST['latitude']) ? trim($_POST['latitude']) : null;
        $longitude          = !empty($_POST['longitude']) ? trim($_POST['longitude']) : null;
        $laporan_id         = $_POST['laporan_id'] ?? null; 

        $folder_tanggal = "assets/uploads/laporan/" . $tanggal_laporan . "/";
        if (!is_dir($folder_tanggal)) {
            mkdir($folder_tanggal, 0777, true);
        }

        $foto_bukti = null;

        if (!empty($_POST['captured_image'])) {
            $data_uri = $_POST['captured_image'];
            $encoded_image = explode(",", $data_uri)[1];
            $decoded_image = base64_decode($encoded_image);
            $foto_nama_file = "laporan_cam_" . time() . "_" . uniqid() . ".jpg";
            
            file_put_contents($folder_tanggal . $foto_nama_file, $decoded_image);
            $foto_bukti = $tanggal_laporan . "/" . $foto_nama_file;

        } elseif (isset($_FILES['foto_bukti']) && $_FILES['foto_bukti']['error'] == 0) {
            $ext = pathinfo($_FILES['foto_bukti']['name'], PATHINFO_EXTENSION);
            $foto_nama_file = "laporan_" . time() . "_" . uniqid() . "." . $ext;
            
            move_uploaded_file($_FILES['foto_bukti']['tmp_name'], $folder_tanggal . $foto_nama_file);
            $foto_bukti = $tanggal_laporan . "/" . $foto_nama_file;
        }

        if (!empty($tanggal_laporan) && !empty($kategori_tugas) && !empty($deskripsi_kegiatan)) {
            if (!empty($laporan_id)) {
                if ($foto_bukti) {
                    $stmt_old = $conn->prepare("SELECT foto_bukti FROM laporan_harian WHERE id = ? AND pekerja_id = ?");
                    $stmt_old->bind_param("ii", $laporan_id, $pekerja_id);
                    $stmt_old->execute();
                    $old_data = $stmt_old->get_result()->fetch_assoc();
                    $stmt_old->close();

                    if ($old_data && !empty($old_data['foto_bukti']) && file_exists("assets/uploads/laporan/" . $old_data['foto_bukti'])) {
                        unlink("assets/uploads/laporan/" . $old_data['foto_bukti']);
                    }

                    $stmt = $conn->prepare("UPDATE laporan_harian SET tanggal_laporan = ?, kategori_tugas = ?, deskripsi_kegiatan = ?, kendala = ?, foto_bukti = ?, latitude = ?, longitude = ? WHERE id = ? AND pekerja_id = ?");
                    $stmt->bind_param("sssssssid", $tanggal_laporan, $kategori_tugas, $deskripsi_kegiatan, $kendala, $foto_bukti, $latitude, $longitude, $laporan_id, $pekerja_id);
                } else {
                    $stmt = $conn->prepare("UPDATE laporan_harian SET tanggal_laporan = ?, kategori_tugas = ?, deskripsi_kegiatan = ?, kendala = ?, latitude = ?, longitude = ? WHERE id = ? AND pekerja_id = ?");
                    $stmt->bind_param("ssssssii", $tanggal_laporan, $kategori_tugas, $deskripsi_kegiatan, $kendala, $latitude, $longitude, $laporan_id, $pekerja_id);
                }

                if ($stmt->execute()) {
                    $stmt->close();
                    echo "<script>window.location='laporan-harian.php?status=update_sukses';</script>";
                    exit;
                } else {
                    $error = "Gagal memperbarui laporan: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $created_at = date('Y-m-d H:i:s');
                $stmt = $conn->prepare("INSERT INTO laporan_harian (pekerja_id, pelanggan_id, tanggal_laporan, kategori_tugas, deskripsi_kegiatan, kendala, foto_bukti, latitude, longitude, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iissssssss", $pekerja_id, $pelanggan_id, $tanggal_laporan, $kategori_tugas, $deskripsi_kegiatan, $kendala, $foto_bukti, $latitude, $longitude, $created_at);

                if ($stmt->execute()) {
                    $stmt->close();
                    echo "<script>window.location='laporan-harian.php?status=sukses';</script>";
                    exit;
                } else {
                    $error = "Gagal menyimpan laporan ke database: " . $stmt->error;
                }
                $stmt->close();
            }
        } else {
            $error = "Mohon lengkapi kolom wajib (Tanggal, Kategori, Deskripsi).";
        }
    }
}

$riwayat_laporan = [];
if ($pekerja_id) {
    $stmt_riwayat = $conn->prepare("SELECT l.*, a.nama_lengkap AS nama_admin_koordinator FROM laporan_harian l LEFT JOIN admins a ON l.admin_id = a.id WHERE l.pekerja_id = ? ORDER BY l.tanggal_laporan DESC, l.created_at DESC");
    $stmt_riwayat->bind_param("i", $pekerja_id);
    $stmt_riwayat->execute();
    $riwayat_laporan = $stmt_riwayat->get_result();
    $stmt_riwayat->close();
}
?>

<!-- Include Sidebar -->
<?php include 'sidebar.php'; ?>

<!-- Main Wrapper -->
<main class="flex-1 flex flex-col h-screen overflow-y-auto bg-slate-50">
    <!-- Top Bar -->
    <header class="bg-white border-b border-slate-200 px-6 md:px-8 py-4 flex justify-between items-center shadow-sm sticky top-0 z-30">
        <div class="flex items-center space-x-3">
            <button id="hamburgerToggle" class="md:hidden text-slate-700 focus:outline-none p-1.5 rounded-xl hover:bg-slate-100 transition">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <h2 class="text-xs md:text-sm font-bold text-slate-800">Form Laporan Harian Peserta</h2>
        </div>
        <span class="text-xs text-slate-500 font-medium hidden sm:inline">Halo, <b><?php echo htmlspecialchars($_SESSION['peserta_nama'] ?? 'Peserta'); ?></b></span>
    </header>

    <!-- Content Body -->
    <div class="p-4 sm:p-6 md:p-8 max-w-5xl w-full mx-auto space-y-6">
        
        <!-- Notifikasi & Status -->
        <div id="alertNotification">
            <?php if (strtolower($status_peserta) === 'diperiksa'): ?>
                <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-4 text-xs md:text-sm flex items-start shadow-sm gap-3">
                    <span class="text-base">⏳</span>
                    <div>
                        <b>Status Pendaftaran Anda: Diperiksa.</b><br>
                        Anda belum dapat mengirimkan laporan harian karena akun Anda masih menunggu verifikasi/persetujuan dari administrator LPK.
                    </div>
                </div>
            <?php elseif (!$pekerja_id): ?>
                <div class="bg-rose-50 border border-rose-200 text-rose-800 p-4 rounded-2xl mb-4 text-xs md:text-sm flex items-start shadow-sm gap-3">
                    <span class="text-base">⚠️</span>
                    <div>
                        <b>Data Pekerja Belum Terdaftar.</b><br>
                        Akun Anda sudah diterima, namun data Anda belum dimasukkan ke dalam daftar penempatan pekerja oleh admin. Silakan hubungi admin LPK.
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($sukses)): ?>
                <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-xl mb-4 text-xs flex items-center shadow-sm">
                    <span>✅ <?php echo $sukses; ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="bg-rose-50 border border-rose-200 text-rose-800 p-4 rounded-xl mb-4 text-xs flex items-center shadow-sm">
                    <span>⚠️ <?php echo $error; ?></span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Halaman Utama -->
        <div class="bg-white border border-slate-200 rounded-3xl p-5 sm:p-8 shadow-sm">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-slate-900">Riwayat Laporan Saya</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Daftar laporan harian yang telah Anda kirimkan selama penempatan pelatihan.</p>
                </div>
                
                <?php if (strtolower($status_peserta) !== 'diperiksa' && $pekerja_id): ?>
                    <button type="button" onclick="openModalTambah()" class="w-full sm:w-auto bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2.5 rounded-xl text-xs transition shadow-md inline-flex items-center justify-center gap-2 cursor-pointer">
                        <span>➕ Tambah Laporan Baru</span>
                    </button>
                <?php endif; ?>
            </div>

            <!-- TAMPILAN RESPONSIF: DESKTOP & MOBILE -->
            <div class="space-y-4">
                <?php if ($riwayat_laporan && $riwayat_laporan->num_rows > 0): ?>
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-slate-700">
                                    <th class="p-3 font-semibold">Tanggal</th>
                                    <th class="p-3 font-semibold">Kategori</th>
                                    <th class="p-3 font-semibold">Deskripsi Kegiatan</th>
                                    <th class="p-3 font-semibold">Kendala</th>
                                    <th class="p-3 font-semibold">Foto & Koordinat</th>
                                    <th class="p-3 font-semibold text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-600">
                                <?php while ($row = $riwayat_laporan->fetch_assoc()): 
                                    $total_pesan_koordinator_sekarang = 0;
                                    if (!empty($row['masukan_koordinator'])) {
                                        preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $row['masukan_koordinator'], $matches);
                                        if (!empty($matches[1])) {
                                            foreach ($matches[1] as $sender) {
                                                if (stripos(trim($sender), 'peserta') === false) {
                                                    $total_pesan_koordinator_sekarang++;
                                                }
                                            }
                                        }
                                    }
                                    $last_read_count = intval($row['last_read_count'] ?? 0);
                                    $jumlah_pesan_baru = $total_pesan_koordinator_sekarang - $last_read_count;
                                    if ($jumlah_pesan_baru < 0) {
                                        $jumlah_pesan_baru = 0;
                                    }
                                ?>
                                    <tr>
                                        <td class="p-3 whitespace-nowrap"><?php echo htmlspecialchars($row['tanggal_laporan']); ?></td>
                                        <td class="p-3 whitespace-nowrap">
                                            <span class="bg-emerald-50 text-emerald-700 px-2.5 py-1 rounded-lg font-medium">
                                                <?php echo htmlspecialchars($row['kategori_tugas']); ?>
                                            </span>
                                        </td>
                                        <td class="p-3 max-w-xs">
                                            <p><?php echo nl2br(htmlspecialchars($row['deskripsi_kegiatan'])); ?></p>
                                        </td>
                                        <td class="p-3"><?php echo !empty($row['kendala']) ? nl2br(htmlspecialchars($row['kendala'])) : '<span class="text-slate-400 italic">Tidak ada</span>'; ?></td>
                                        <td class="p-3 whitespace-nowrap space-y-1">
                                            <?php if (!empty($row['foto_bukti'])): ?>
                                                <div><a href="assets/uploads/laporan/<?php echo htmlspecialchars($row['foto_bukti']); ?>" target="_blank" class="text-emerald-600 hover:underline font-medium">🖼️ Lihat Foto</a></div>
                                            <?php else: ?>
                                                <div><span class="text-slate-400 italic">Tanpa Foto</span></div>
                                            <?php endif; ?>

                                            <?php if (!empty($row['latitude']) && !empty($row['longitude'])): ?>
                                                <div class="text-[11px] text-indigo-600 font-medium">📍 <?php echo htmlspecialchars($row['latitude']); ?>, <?php echo htmlspecialchars($row['longitude']); ?></div>
                                            <?php else: ?>
                                                <div class="text-[11px] text-slate-400 italic">📍 Tanpa Koordinat</div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-3 whitespace-nowrap text-center space-x-1">
                                            <button type="button" onclick='bukaDetailModal(<?php echo json_encode($row); ?>, this)' class="relative bg-indigo-50 text-indigo-700 hover:bg-indigo-100 px-2.5 py-1.5 rounded-lg font-medium transition inline-flex items-center gap-1 cursor-pointer">
                                                💬 Pesan
                                                <?php if ($jumlah_pesan_baru > 0): ?>
                                                    <span class="absolute -top-1.5 -right-1.5 bg-rose-500 text-white text-[9px] px-1.5 py-0.5 rounded-full font-extrabold animate-pulse"><?php echo $jumlah_pesan_baru; ?></span>
                                                <?php endif; ?>
                                            </button>
                                            <button type="button" onclick='openModalEdit(<?php echo json_encode($row); ?>)' class="bg-amber-50 text-amber-700 hover:bg-amber-100 px-2.5 py-1.5 rounded-lg font-medium transition inline-block cursor-pointer">
                                                ✏️ Edit
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Card Stack Mobile -->
                    <div class="md:hidden space-y-4">
                        <?php 
                        $riwayat_laporan->data_seek(0);
                        while ($row = $riwayat_laporan->fetch_assoc()): 
                            $total_pesan_koordinator_sekarang = 0;
                            if (!empty($row['masukan_koordinator'])) {
                                preg_match_all('/\[(.*?) - \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\]:/i', $row['masukan_koordinator'], $matches);
                                if (!empty($matches[1])) {
                                    foreach ($matches[1] as $sender) {
                                        if (stripos(trim($sender), 'peserta') === false) {
                                            $total_pesan_koordinator_sekarang++;
                                        }
                                    }
                                }
                            }
                            $last_read_count = intval($row['last_read_count'] ?? 0);
                            $jumlah_pesan_baru = $total_pesan_koordinator_sekarang - $last_read_count;
                            if ($jumlah_pesan_baru < 0) {
                                $jumlah_pesan_baru = 0;
                            }
                        ?>
                            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3 shadow-xs text-xs">
                                <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                                    <span class="font-bold text-slate-900">📅 <?php echo htmlspecialchars($row['tanggal_laporan']); ?></span>
                                    <span class="bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-md font-semibold text-[10px]">
                                        <?php echo htmlspecialchars($row['kategori_tugas']); ?>
                                    </span>
                                </div>
                                <div>
                                    <p class="font-semibold text-slate-400 uppercase text-[10px]">Deskripsi Kegiatan:</p>
                                    <p class="text-slate-700 mt-0.5"><?php echo nl2br(htmlspecialchars($row['deskripsi_kegiatan'])); ?></p>
                                </div>
                                <div>
                                    <p class="font-semibold text-slate-400 uppercase text-[10px]">Kendala:</p>
                                    <p class="text-slate-600 mt-0.5"><?php echo !empty($row['kendala']) ? nl2br(htmlspecialchars($row['kendala'])) : '<span class="italic text-slate-400">Tidak ada kendala</span>'; ?></p>
                                </div>
                                <div class="flex justify-between items-center pt-2 border-t border-slate-200">
                                    <div class="space-y-0.5">
                                        <?php if (!empty($row['foto_bukti'])): ?>
                                            <div><a href="assets/uploads/laporan/<?php echo htmlspecialchars($row['foto_bukti']); ?>" target="_blank" class="text-emerald-600 font-semibold hover:underline text-[11px]">🖼️ Lihat Foto</a></div>
                                        <?php else: ?>
                                            <div class="text-[11px] text-slate-400 italic">Tanpa Foto</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex gap-1.5">
                                        <button type="button" onclick='bukaDetailModal(<?php echo json_encode($row); ?>, this)' class="relative bg-indigo-50 text-indigo-700 px-3 py-1.5 rounded-lg font-semibold text-[11px] inline-flex items-center gap-1">
                                            💬 Pesan
                                            <?php if ($jumlah_pesan_baru > 0): ?>
                                                <span class="absolute -top-1.5 -right-1.5 bg-rose-500 text-white text-[9px] px-1.5 py-0.5 rounded-full font-extrabold animate-pulse"><?php echo $jumlah_pesan_baru; ?></span>
                                            <?php endif; ?>
                                        </button>
                                        <button type="button" onclick='openModalEdit(<?php echo json_encode($row); ?>)' class="bg-amber-50 text-amber-700 px-3 py-1.5 rounded-lg font-semibold text-[11px]">
                                            ✏️ Edit
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>

                <?php else: ?>
                    <div class="p-8 text-center text-slate-400 italic text-xs">Belum ada laporan harian yang dikirimkan.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<!-- MODAL FORM TAMBAH / EDIT LAPORAN (POP-UP) -->
<div id="formModal" class="fixed inset-0 z-50 hidden bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl overflow-hidden flex flex-col max-h-[90vh]" onclick="event.stopPropagation()">
        <div class="bg-indigo-600 px-6 py-4 flex justify-between items-center text-white shrink-0">
            <h3 id="formModalTitle" class="font-bold text-base">Tambah Laporan Harian</h3>
            <button onclick="closeFormModal()" class="text-white text-xl font-bold cursor-pointer">&times;</button>
        </div>
        
        <form action="laporan-harian.php" method="POST" enctype="multipart/form-data" class="p-6 overflow-y-auto space-y-4 text-xs text-slate-700 flex-grow">
            <input type="hidden" name="laporan_id" id="modalLaporanId">
            <input type="hidden" name="captured_image" id="capturedImageInput">
            <input type="hidden" name="kategori_tugas" value="<?php echo htmlspecialchars($spesialisasi_pekerja); ?>">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Tanggal Laporan *</label>
                    <input type="date" name="tanggal_laporan" id="modalTanggal" required value="<?php echo date('Y-m-d'); ?>" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Kategori Tugas (Spesialisasi) *</label>
                    <input type="text" id="modalKategoriDisplay" value="<?php echo htmlspecialchars($spesialisasi_pekerja); ?>" disabled class="w-full bg-slate-100 text-slate-600 border border-slate-300 rounded-xl px-3 py-2.5 font-medium cursor-not-allowed">
                </div>
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Deskripsi Kegiatan / Tindakan *</label>
                <textarea name="deskripsi_kegiatan" id="modalDeskripsi" rows="3" required class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-indigo-500" placeholder="Tuliskan aktivitas atau tindakan di lapangan..."></textarea>
            </div>

            <div>
                <label class="block font-semibold text-slate-700 mb-1">Kendala / Catatan Khusus (Opsional)</label>
                <textarea name="kendala" id="modalKendala" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-indigo-500" placeholder="Tuliskan kendala jika ada..."></textarea>
            </div>

            <!-- GPS -->
            <div class="p-3 bg-slate-50 rounded-2xl border border-slate-200 space-y-2">
                <div class="flex justify-between items-center">
                    <label class="font-semibold text-slate-700">Koordinat Lokasi Tugas</label>
                    <button type="button" onclick="ambilLokasiGPS()" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-600 font-semibold px-2.5 py-1 rounded-lg transition text-[11px] cursor-pointer">
                        📍 Ambil Lokasi
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="latitude" id="latitude" placeholder="Latitude" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs">
                    <input type="text" name="longitude" id="longitude" placeholder="Longitude" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs">
                </div>
                <p id="lokasiStatus" class="text-[11px] text-slate-500 italic"></p>
            </div>

            <!-- Foto Bukti & Pratinjau -->
            <div>
                <label class="block font-semibold text-slate-700 mb-1">Foto Bukti / Dokumentasi</label>
                <div id="previewContainer" class="mb-2 hidden">
                    <div class="relative inline-block">
                        <img id="imagePreview" src="#" alt="Pratinjau" class="w-24 h-24 object-cover rounded-xl border border-slate-300">
                        <button type="button" onclick="clearPreview()" class="absolute -top-2 -right-2 bg-rose-600 text-white rounded-full w-5 h-5 font-bold text-[10px]">✕</button>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <label class="cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold px-3 py-2 rounded-xl border border-slate-300">
                        📁 Pilih File
                        <input type="file" id="fotoBuktiInput" name="foto_bukti" accept="image/*" class="hidden">
                    </label>
                    <button type="button" onclick="openCameraModal()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-3 py-2 rounded-xl cursor-pointer">
                        📸 Kamera
                    </button>
                </div>
            </div>

            <div class="pt-2 border-t border-slate-100">
                <button type="submit" name="simpan_laporan" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-semibold py-3 rounded-xl transition cursor-pointer text-center">
                    Simpan Laporan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL RIWAYAT PESAN (CHAT BUBBLE DENGAN GAMBAR DI DALAMNYA) -->
<div id="detailModal" class="fixed inset-0 z-50 hidden bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl overflow-hidden flex flex-col max-h-[90vh]" onclick="event.stopPropagation()">
        <div class="bg-indigo-600 px-6 py-4 flex justify-between items-center text-white shrink-0">
            <h3 class="font-bold text-base">Riwayat Pesan / Diskusi</h3>
            <button onclick="tutupDetailModal()" class="text-white text-xl font-bold cursor-pointer">&times;</button>
        </div>
        <div class="p-6 overflow-y-auto space-y-4 text-xs text-slate-700 flex-grow">
            <!-- Menyimpan ID Laporan untuk Proses Balas AJAX -->
            <input type="hidden" id="detailLaporanId">

            <!-- Riwayat Pesan / Balasan (Model Chat Bubble WA dengan Gambar di Dalamnya) -->
            <div>
                <div id="modalDetailRiwayatMasukan" class="bg-slate-100 p-4 rounded-2xl border border-slate-200 max-h-80 overflow-y-auto space-y-3">
                    <p class="italic text-slate-400 text-center py-2" id="modalDetailMasukan">Belum ada balasan.</p>
                </div>
            </div>

            <!-- Form Balasan Pesan dari Peserta (Dilengkapi Tombol Kamera / File Gambar) -->
            <div class="pt-2 border-t border-slate-200 space-y-2 bg-indigo-50/50 p-3 rounded-2xl border border-indigo-100">
                <label class="block font-semibold text-indigo-900">Balas Pesan / Kirim Gambar ke Koordinator:</label>
                <input type="text" id="inputBalasanPeserta" placeholder="Tulis balasan atau pertanyaan..." class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-indigo-500">
                
                <div class="flex flex-col sm:flex-row items-center justify-between gap-2 pt-1">
                    <div>
                        <label class="block text-[10px] font-semibold text-slate-600 mb-0.5">Lampirkan Gambar (Galeri / Kamera):</label>
                        <input type="file" id="inputGambarBalasanPeserta" accept="image/*" capture="environment" class="w-full text-[10px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:bg-sky-600 file:text-white cursor-pointer">
                    </div>
                    <button type="button" onclick="kirimBalasanPeserta()" class="w-full sm:w-auto bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2 rounded-xl transition cursor-pointer text-xs">
                        Kirim 💬
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL KAMERA -->
<div id="cameraModal" class="fixed inset-0 z-50 hidden bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full shadow-2xl overflow-hidden flex flex-col p-6 text-center">
        <div class="flex justify-between items-center mb-2">
            <h3 class="font-bold text-slate-900 text-base">📸 Ambil Foto Kamera</h3>
            <button type="button" onclick="switchCamera()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold px-3 py-1.5 rounded-xl transition flex items-center gap-1 cursor-pointer">
                <span>🔄 Putar Kamera</span>
            </button>
        </div>
        <p class="text-xs text-slate-500 mb-4">Pastikan posisi objek / wajah Anda terlihat jelas di dalam kotak.</p>
        
        <div class="relative w-full h-64 bg-slate-900 rounded-2xl overflow-hidden mb-4 shadow-inner">
            <video id="cameraStream" autoplay playsinline class="w-full h-full object-cover"></video>
            <canvas id="cameraCanvas" class="hidden"></canvas>
        </div>

        <div class="flex gap-3">
            <button type="button" onclick="closeCameraModal()" class="flex-1 bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold py-2.5 rounded-xl text-xs transition cursor-pointer">
                Batal
            </button>
            <button type="button" onclick="capturePhoto()" class="flex-1 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold py-2.5 rounded-xl text-xs transition shadow-md cursor-pointer">
                📸 Ambil Foto
            </button>
        </div>
    </div>
</div>

<script>
    const formModal = document.getElementById('formModal');
    const formModalTitle = document.getElementById('formModalTitle');
    const modalLaporanId = document.getElementById('modalLaporanId');
    const modalTanggal = document.getElementById('modalTanggal');
    const modalDeskripsi = document.getElementById('modalDeskripsi');
    const modalKendala = document.getElementById('modalKendala');
    const latitudeInput = document.getElementById('latitude');
    const longitudeInput = document.getElementById('longitude');
    const lokasiStatus = document.getElementById('lokasiStatus');

    const fotoBuktiInput = document.getElementById('fotoBuktiInput');
    const previewContainer = document.getElementById('previewContainer');
    const imagePreview = document.getElementById('imagePreview');
    const capturedImageInput = document.getElementById('capturedImageInput');

    function openModalTambah() {
        formModalTitle.textContent = "Tambah Laporan Harian";
        modalLaporanId.value = "";
        modalTanggal.value = "<?php echo date('Y-m-d'); ?>";
        modalDeskripsi.value = "";
        modalKendala.value = "";
        latitudeInput.value = "";
        longitudeInput.value = "";
        lokasiStatus.textContent = "";
        clearPreview();
        formModal.classList.remove('hidden');
    }

    function openModalEdit(data) {
        formModalTitle.textContent = "Edit Laporan Harian";
        modalLaporanId.value = data.id;
        modalTanggal.value = data.tanggal_laporan;
        modalDeskripsi.value = data.deskripsi_kegiatan;
        modalKendala.value = data.kendala || "";
        latitudeInput.value = data.latitude || "";
        longitudeInput.value = data.longitude || "";
        lokasiStatus.textContent = "";

        if (data.foto_bukti) {
            imagePreview.src = "assets/uploads/laporan/" + data.foto_bukti;
            previewContainer.classList.remove('hidden');
        } else {
            clearPreview();
        }

        formModal.classList.remove('hidden');
    }

    function closeFormModal() {
        formModal.classList.add('hidden');
    }

    const cameraModal = document.getElementById('cameraModal');
    const cameraStream = document.getElementById('cameraStream');
    const cameraCanvas = document.getElementById('cameraCanvas');
    let mediaStream = null;
    let currentFacingMode = 'environment';

    if (fotoBuktiInput) {
        fotoBuktiInput.addEventListener('change', function(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                    previewContainer.classList.remove('hidden');
                    capturedImageInput.value = "";
                }
                reader.readAsDataURL(file);
            }
        });
    }

    async function openCameraModal() {
        cameraModal.classList.remove('hidden');
        await startCamera(currentFacingMode);
    }

    async function startCamera(facingMode) {
        if (mediaStream) {
            mediaStream.getTracks().forEach(track => track.stop());
        }
        try {
            mediaStream = await navigator.mediaDevices.getUserMedia({ 
                video: { facingMode: facingMode }, 
                audio: false 
            });
            cameraStream.srcObject = mediaStream;
        } catch (err) {
            alert("Tidak dapat mengakses kamera perangkat Anda.");
            closeCameraModal();
        }
    }

    async function switchCamera() {
        currentFacingMode = (currentFacingMode === 'environment') ? 'user' : 'environment';
        await startCamera(currentFacingMode);
    }

    function closeCameraModal() {
        if (mediaStream) {
            mediaStream.getTracks().forEach(track => track.stop());
            mediaStream = null;
        }
        cameraModal.classList.add('hidden');
    }

    function capturePhoto() {
        const width = cameraStream.videoWidth;
        const height = cameraStream.videoHeight;
        cameraCanvas.width = width;
        cameraCanvas.height = height;

        const ctx = cameraCanvas.getContext('2d');
        ctx.drawImage(cameraStream, 0, 0, width, height);

        const dataUrl = cameraCanvas.toDataURL('image/jpeg', 0.85);
        imagePreview.src = dataUrl;
        previewContainer.classList.remove('hidden');
        capturedImageInput.value = dataUrl;
        fotoBuktiInput.value = "";

        closeCameraModal();
    }

    function clearPreview() {
        imagePreview.src = "#";
        previewContainer.classList.add('hidden');
        capturedImageInput.value = "";
        fotoBuktiInput.value = "";
    }

    function ambilLokasiGPS() {
        if (!navigator.geolocation) {
            lokasiStatus.textContent = "❌ Browser tidak mendukung Geolocation.";
            return;
        }
        lokasiStatus.textContent = "⏳ Mendeteksi lokasi GPS...";
        navigator.geolocation.getCurrentPosition(
            (position) => {
                latitudeInput.value = position.coords.latitude;
                longitudeInput.value = position.coords.longitude;
                lokasiStatus.textContent = "✅ Lokasi berhasil didapatkan!";
            },
            (error) => {
                lokasiStatus.textContent = "❌ Gagal mendeteksi lokasi.";
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
        );
    }

    const detailModal = document.getElementById('detailModal');
    const detailLaporanId = document.getElementById('detailLaporanId');
    const modalDetailRiwayatMasukan = document.getElementById('modalDetailRiwayatMasukan');
    const inputBalasanPeserta = document.getElementById('inputBalasanPeserta');
    const inputGambarBalasanPeserta = document.getElementById('inputGambarBalasanPeserta');

    // Fungsi render chat dengan dukungan otomatis pembacaan tag [img:filename] di dalam gelembung chat
    function renderChatRiwayat(rawText) {
        const container = modalDetailRiwayatMasukan;
        container.innerHTML = '';

        if (!rawText || rawText.trim() === '') {
            container.innerHTML = '<p class="italic text-slate-400 text-center py-2">Belum ada balasan.</p>';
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
                bubbleWrapper.className = `flex flex-col ${isPeserta ? 'items-end' : 'items-start'} mb-2`;

                const infoLabel = document.createElement('span');
                infoLabel.className = 'text-[10px] text-slate-400 mb-0.5 px-1';
                infoLabel.textContent = `${senderInfo} • ${timestamp}`;

                const bubble = document.createElement('div');
                bubble.className = `max-w-[85%] px-3.5 py-2.5 rounded-2xl text-xs whitespace-pre-line leading-relaxed shadow-xs ${
                    isPeserta 
                        ? 'bg-indigo-600 text-white rounded-br-xs' 
                        : 'bg-white border border-slate-200 text-slate-800 rounded-bl-xs'
                }`;

                // Cek apakah ada lampiran gambar di dalam teks chat
                const imgMatch = messageContent.match(/\[img:(.*?)\]/);
                if (imgMatch) {
                    const imgFilename = imgMatch[1];
                    const cleanText = messageContent.replace(/\[img:.*?\]/g, '').trim();

                    if (cleanText) {
                        const textNode = document.createElement('p');
                        textNode.textContent = cleanText;
                        bubble.appendChild(textNode);
                    }

                    const imgAnchor = document.createElement('a');
                    imgAnchor.href = `assets/uploads/laporan/${imgFilename}`;
                    imgAnchor.target = '_blank';
                    imgAnchor.className = 'block mt-2 rounded-xl overflow-hidden border border-white/20 max-w-[200px] shadow-xs';

                    const imgEl = document.createElement('img');
                    imgEl.src = `assets/uploads/laporan/${imgFilename}`;
                    imgEl.className = 'w-full h-auto object-cover hover:scale-105 transition';

                    imgAnchor.appendChild(imgEl);
                    bubble.appendChild(imgAnchor);
                } else {
                    bubble.textContent = messageContent;
                }

                bubbleWrapper.appendChild(infoLabel);
                bubbleWrapper.appendChild(bubble);
                container.appendChild(bubbleWrapper);
            } else {
                const p = document.createElement('p');
                p.className = 'text-slate-600 bg-white p-2.5 rounded-xl border border-slate-200 text-xs';
                p.textContent = part;
                container.appendChild(p);
            }
        });

        container.scrollTop = container.scrollHeight;
    }

    function bukaDetailModal(data, btnElement) {
        detailLaporanId.value = data.id;

        renderChatRiwayat(data.masukan_koordinator);

        fetch(`laporan-harian.php?mark_read=${data.id}`)
            .then(() => {
                if (btnElement) {
                    const badge = btnElement.querySelector('span');
                    if (badge) badge.remove();
                }
            });

        detailModal.classList.remove('hidden');
    }

    function kirimBalasanPeserta() {
        const laporanId = detailLaporanId.value;
        const isiPesan = inputBalasanPeserta.value.trim();
        const fileGambar = inputGambarBalasanPeserta.files[0];

        if (!laporanId) {
            alert("ID Laporan tidak ditemukan!");
            return;
        }

        if (!isiPesan && !fileGambar) {
            alert("Tuliskan pesan balasan atau pilih/jepret gambar terlebih dahulu!");
            return;
        }

        const formData = new FormData();
        formData.append('kirim_pesan_peserta', '1');
        formData.append('laporan_id', laporanId);
        formData.append('isi_pesan', isiPesan);
        if (fileGambar) {
            formData.append('gambar_balasan', fileGambar);
        }

        fetch('laporan-harian.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(response => {
            if (response.status === 'success') {
                const timestamp = new Date().toLocaleDateString('id-ID') + ' ' + new Date().toLocaleTimeString('id-ID', {hour: '2-digit', minute:'2-digit'});
                
                const container = modalDetailRiwayatMasukan;
                if (container.querySelector('.italic')) {
                    container.innerHTML = '';
                }

                const bubbleWrapper = document.createElement('div');
                bubbleWrapper.className = 'flex flex-col items-end mb-2';

                const infoLabel = document.createElement('span');
                infoLabel.className = 'text-[10px] text-slate-400 mb-0.5 px-1';
                infoLabel.textContent = `Peserta • ${timestamp}`;

                const bubble = document.createElement('div');
                bubble.className = 'max-w-[85%] px-3.5 py-2.5 rounded-2xl text-xs whitespace-pre-line leading-relaxed shadow-xs bg-indigo-600 text-white rounded-br-xs';
                
                if (isiPesan) {
                    const p = document.createElement('p');
                    p.textContent = isiPesan;
                    bubble.appendChild(p);
                }

                if (fileGambar) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const imgAnchor = document.createElement('a');
                        imgAnchor.href = e.target.result;
                        imgAnchor.target = '_blank';
                        imgAnchor.className = 'block mt-2 rounded-xl overflow-hidden border border-white/20 max-w-[200px] shadow-xs';

                        const imgEl = document.createElement('img');
                        imgEl.src = e.target.result;
                        imgEl.className = 'w-full h-auto object-cover';

                        imgAnchor.appendChild(imgEl);
                        bubble.appendChild(imgAnchor);
                        container.scrollTop = container.scrollHeight;
                    }
                    reader.readAsDataURL(fileGambar);
                } else {
                    bubble.textContent = isiPesan;
                }

                bubbleWrapper.appendChild(infoLabel);
                bubbleWrapper.appendChild(bubble);
                container.appendChild(bubbleWrapper);
                container.scrollTop = container.scrollHeight;

                inputBalasanPeserta.value = '';
                inputGambarBalasanPeserta.value = '';
            } else {
                alert("Gagal mengirim pesan: " + (response.message || 'Kesalahan server.'));
            }
        })
        .catch(err => {
            console.error(err);
            alert("Terjadi kesalahan koneksi saat mengirim balasan.");
        });
    }

    function tutupDetailModal() {
        detailModal.classList.add('hidden');
        location.reload();
    }

    setTimeout(() => {
        const alertBox = document.getElementById('alertNotification');
        if (alertBox) {
            alertBox.style.transition = "opacity 0.5s ease";
            alertBox.style.opacity = "0";
            setTimeout(() => alertBox.remove(), 500);
        }
        if (window.history.replaceState) {
            const cleanUrl = window.location.protocol + "//" + window.location.host + window.location.pathname;
            window.history.replaceState({path: cleanUrl}, '', cleanUrl);
        }
    }, 3000);

    function cekPembaruanPeserta() {
        const detailModal = document.getElementById('detailModal');
        if (!detailModal.classList.contains('hidden')) {
            return; 
        }

        fetch('laporan-harian.php')
            .then(response => response.text())
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                
                const newTableContent = doc.querySelector('.space-y-4');
                const currentContent = document.querySelector('.space-y-4');
                
                if (newTableContent && currentContent) {
                    if (newTableContent.innerHTML.trim() !== currentContent.innerHTML.trim()) {
                        currentContent.innerHTML = newTableContent.innerHTML;
                    }
                }
            })
            .catch(err => console.error("Gagal memeriksa pembaruan:", err));
    }

    setInterval(cekPembaruanPeserta, 5000);
</script>

<?php include 'footer.php'; ?>