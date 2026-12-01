<?php
// Panggil file konfigurasi database
include 'config.php'; 

// =========================================================================
// FITUR PENCARIAN AJAX (TERINTEGRASI DI HALAMAN INI)
// =========================================================================
if (isset($_GET['ajax_cari']) && $_GET['ajax_cari'] == '1') {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');

    $keyword = isset($_GET['keyword']) ? trim($_GET['keyword']) : '';

    if (empty($keyword)) {
        echo json_encode(['status' => 'error', 'message' => 'Silakan masukkan Nama atau NIK terlebih dahulu!']);
        exit;
    }

    if (isset($conn) && !$conn->connect_error) {
        // Mengambil kolom sertifikat dari tabel pendaftaran
        $stmt = $conn->prepare("SELECT nama_lengkap, nik, telepon, program_pilihan, tanggal_daftar, status, sertifikat FROM pendaftaran WHERE nama_lengkap LIKE ? OR nik LIKE ?");
        if ($stmt) {
            $searchTerm = "%" . $keyword . "%";
            $stmt->bind_param("ss", $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows > 0) {
                $data = [];
                while ($row = $result->fetch_assoc()) {
                    $data[] = [
                        'nama_lengkap'    => htmlspecialchars($row['nama_lengkap']),
                        'nik'             => htmlspecialchars($row['nik'] ?? '-'),
                        'telepon'         => htmlspecialchars($row['telepon']),
                        'program_pilihan' => htmlspecialchars($row['program_pilihan']),
                        'tanggal_daftar'  => htmlspecialchars($row['tanggal_daftar']),
                        'status'          => htmlspecialchars($row['status']),
                        'sertifikat'      => htmlspecialchars($row['sertifikat'] ?? '')
                    ];
                }
                echo json_encode(['status' => 'success', 'data' => $data]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Data peserta tidak ditemukan dengan Nama atau NIK tersebut.']);
            }
            $stmt->close();
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Kesalahan pada query database.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Koneksi database gagal.']);
    }
    exit;
}

// Nilai default pengaman jika tabel belum ada atau kosong
$pendaftaran = [
    'gelombang'       => 'Gelombang Reguler',
    'program'         => 'Caregiver Lansia,',
    'lokasi'          => 'Cianjur, Jawa Barat',
    'telepon_panitia' => '081220192571',
    'status'          => 'Aktif'
];

if (isset($conn) && !$conn->connect_error) {
    $check_table = $conn->query("SHOW TABLES LIKE 'pendaftaran_info'");
    if ($check_table && $check_table->num_rows > 0) {
        $result = $conn->query("SELECT * FROM pendaftaran_info ORDER BY id DESC LIMIT 1");
        if ($result && $result->num_rows > 0) {
            $pendaftaran = $result->fetch_assoc();
        }
    }
}

// Query Total Pelanggan & Ambil Data untuk Peta Persebaran
$total_pelanggan = 0;
$pelanggan_markers = [];
if (isset($conn) && !$conn->connect_error) {
    $check_pelanggan = $conn->query("SHOW TABLES LIKE 'pelanggan'");
    if ($check_pelanggan && $check_pelanggan->num_rows > 0) {
        $res_total = $conn->query("SELECT COUNT(*) as total FROM pelanggan");
        if ($res_total) {
            $total_pelanggan = $res_total->fetch_assoc()['total'];
        }
        $result_peta = $conn->query("SELECT * FROM pelanggan WHERE koordinat IS NOT NULL AND koordinat != ''");
        if ($result_peta) {
            while ($m_row = $result_peta->fetch_assoc()) {
                $pelanggan_markers[] = $m_row;
            }
        }
    }
}

// Inisialisasi variabel dengan aman agar tidak terjadi Undefined Variable
$gelombang       = isset($pendaftaran['gelombang']) ? $pendaftaran['gelombang'] : 'Gelombang Reguler';
$status_db       = isset($pendaftaran['status']) ? $pendaftaran['status'] : 'Aktif';
$is_aktif        = (strtolower($status_db) === 'aktif');
$telepon_panitia = isset($pendaftaran['telepon_panitia']) ? $pendaftaran['telepon_panitia'] : '081220192571';
$formatted_phone = preg_replace('/^0/', '62', $telepon_panitia);
$lokasi          = isset($pendaftaran['lokasi']) ? $pendaftaran['lokasi'] : 'Cianjur, Jawa Barat';
$program         = isset($pendaftaran['program']) ? $pendaftaran['program'] : 'Caregiver Lansia & Early Childhood Care';

// 1. Tentukan apakah statusnya Aktif atau Tidak Aktif
$is_aktif = (isset($status_db) && $status_db == 'Aktif');

// 2. Definisikan variabel $status_teks agar tidak muncul warning undefined variable
$status_teks = $is_aktif ? 'Dibuka' : 'Ditutup';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LPK Politeknik Bhakti Kencana</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- AOS Library CSS untuk Animasi Masuk/Keluar -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Leaflet CSS untuk Peta -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <style>
        :root {
            --p-white: #FFFFFF;
            --p-light-gray: #F3F4F6;
            --p-black: #111111;
        }

        body {
            background-color: var(--p-white);
            color: var(--p-black);
        }

        .txt-hitam {
            color: var(--p-black);
        }

        /* Tombol Booking tegas Hitam, Putih & Abu Cerah */
        .btn-booking {
            background-color: var(--p-black);
            color: var(--p-white);
            border: 2px solid var(--p-black);
            font-weight: 800;
            letter-spacing: 0.01em;
        }
        .btn-booking:hover {
            background-color: var(--p-white);
            color: var(--p-black);
            border-color: var(--p-black);
        }

        .btn-booking-abu {
            background-color: var(--p-light-gray);
            color: var(--p-black);
            border: 2px solid var(--p-black);
            font-weight: 800;
        }
        .btn-booking-abu:hover {
            background-color: var(--p-black);
            color: var(--p-white);
            border-color: var(--p-black);
        }

        .scrollbar-none::-webkit-scrollbar, .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .scrollbar-none, .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        #pekerjaSlider {
            user-select: none;
            -webkit-user-select: none;
        }
        .parallax-bg {
            will-change: transform;
            transform: translate3d(0, var(--parallax-y, 0px), 0) scale(1.1);
        }
        #layanan-horizontal-track {
            will-change: transform;
        }
        @keyframes scrollMarquee {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }
        #testimonial-track {
            display: flex;
            width: max-content;
        }
        #dashboardPersebaranMap .leaflet-tile-pane {
            filter: grayscale(100%) contrast(105%) brightness(102%);
        }
    </style>
</head>
<body class="antialiased overflow-x-hidden" style="background-color: var(--p-white); color: var(--p-black);">

    <!-- ================= SCROLL PINNING / PROGRESS BAR ================= -->
    <div class="fixed top-0 left-0 right-0 h-1.5 z-[60] pointer-events-none" style="background-color: var(--p-light-gray);">
        <div id="scroll-progress-bar" class="h-full w-0 transition-[width] duration-75 ease-out" style="background-color: var(--p-black);"></div>
    </div>

    <!-- ================= NAVBAR ================= -->
    <nav class="sticky top-0 z-50 border-b backdrop-blur-md" style="background-color: rgba(255, 255, 255, 0.96); border-color: var(--p-light-gray);">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between relative">
            <a href="index.php" class="flex items-center space-x-3 hover:opacity-90 transition-opacity">
                <img src="assets/img/logo.png" alt="Logo LPK" class="w-14 h-14 sm:w-16 sm:h-16 object-contain">
                <div>
                    <span class="block font-extrabold text-base sm:text-lg leading-tight txt-hitam">𝙻𝙿𝙺 𝙿𝙾𝙻𝙸𝚃𝙴𝙺𝙽𝙸𝙺 𝙱𝙷𝙰𝙺𝚃𝙸 𝙺𝙴𝙽𝙲𝙰𝙽𝙰</span>
                    <span class="text-xs font-bold txt-hitam">Training Center</span>
                </div>
            </a>

            <!-- Menu Desktop -->
            <div class="hidden md:flex space-x-8 font-bold txt-hitam">
                <a href="#layanan" class="hover:underline underline-offset-4 transition">Layanan</a>
                <a href="#pegawai-lpk" class="hover:underline underline-offset-4 transition">Pegawai LPK</a>
                <a href="#lpk" class="hover:underline underline-offset-4 transition">Program LPK</a>
                <a href="#keunggulan" class="hover:underline underline-offset-4 transition">Keunggulan</a>
                <a href="#kontak" class="hover:underline underline-offset-4 transition">Kontak</a>
            </div>

            <!-- Tombol Konsultasi & Hamburger Mobile -->
            <div class="flex items-center space-x-3">
                <a href="https://wa.me/6285199274269" target="_blank" class="hidden sm:inline-block px-5 py-2.5 rounded-full text-sm transition btn-booking">
                    WhatsApp Konsultasi
                </a>

                <button id="menu-btn" type="button" class="md:hidden focus:outline-none p-2.5 rounded-xl transition cursor-pointer relative z-50 border" style="background-color: var(--p-light-gray); color: var(--p-black); border-color: var(--p-black);" aria-label="Menu Mobile">
                    <svg id="menu-icon" class="w-6 h-6 pointer-events-none transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path id="icon-path" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Menu Dropdown Mobile -->
        <div id="mobile-menu" class="hidden md:hidden absolute top-20 left-0 w-full backdrop-blur-md border-b px-6 py-6 space-y-4 z-45 transition-all duration-300" style="background-color: var(--p-white); border-color: var(--p-light-gray); color: var(--p-black);">
            <div class="flex flex-col space-y-3 font-bold">
                <a href="#layanan" class="mobile-link transition py-2 border-b block" style="border-color: var(--p-light-gray);">Layanan</a>
                <a href="#pegawai-lpk" class="mobile-link transition py-2 border-b block" style="border-color: var(--p-light-gray);">Pegawai LPK</a>
                <a href="#lpk" class="mobile-link transition py-2 border-b block" style="border-color: var(--p-light-gray);">Program LPK</a>
                <a href="#keunggulan" class="mobile-link transition py-2 border-b block" style="border-color: var(--p-light-gray);">Keunggulan</a>
                <a href="#kontak" class="mobile-link transition py-2 block">Kontak</a>
            </div>
            <div class="pt-2">
                <a href="https://wa.me/6285199274269" target="_blank" class="block text-center px-5 py-3 rounded-xl text-sm transition btn-booking">
                    WhatsApp Konsultasi
                </a>
            </div>
        </div>
    </nav>

    <!-- Script Navbar Interaktif & Toggle Mobile Menu -->
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const menuBtn = document.getElementById('menu-btn');
        const mobileMenu = document.getElementById('mobile-menu');
        const iconPath = document.getElementById('icon-path');
        const mobileLinks = document.querySelectorAll('.mobile-link');

        if (menuBtn && mobileMenu) {
            menuBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                mobileMenu.classList.toggle('hidden');
                const isOpen = !mobileMenu.classList.contains('hidden');
                
                if (isOpen) {
                    iconPath.setAttribute('d', 'M6 18L18 6M6 6l12 12');
                } else {
                    iconPath.setAttribute('d', 'M4 6h16M4 12h16M4 18h16');
                }
            });

            document.addEventListener('click', function (e) {
                if (!mobileMenu.contains(e.target) && !menuBtn.contains(e.target)) {
                    mobileMenu.classList.add('hidden');
                    iconPath.setAttribute('d', 'M4 6h16M4 12h16M4 18h16');
                }
            });

            mobileLinks.forEach(link => {
                link.addEventListener('click', () => {
                    mobileMenu.classList.add('hidden');
                    iconPath.setAttribute('d', 'M4 6h16M4 12h16M4 18h16');
                });
            });
        }
    });
    </script>

    <!-- ================= HERO SECTION (PARALLAX + SLIDER) ================= -->
    <header id="hero-parallax" class="relative py-24 lg:py-36 overflow-hidden border-b" style="background-color: var(--p-light-gray); color: var(--p-black); border-color: var(--p-light-gray);" data-aos="fade" data-aos-duration="1000">
        <div id="hero-slider" class="parallax-bg absolute inset-0 z-0" data-parallax-speed="0.35">
            <div class="hero-slide absolute inset-0 bg-cover bg-center transition-opacity duration-1000 opacity-100" style="background-image: url('assets/hero/slide1.jpg');"></div>
            <div class="hero-slide absolute inset-0 bg-cover bg-center transition-opacity duration-1000 opacity-0" style="background-image: url('assets/hero/slide2.jpg');"></div>
            <div class="hero-slide absolute inset-0 bg-cover bg-center transition-opacity duration-1000 opacity-0" style="background-image: url('assets/hero/slide3.jpg');"></div>
            <div class="absolute inset-0" style="background: linear-gradient(135deg, rgba(255, 255, 255, 0.92) 0%, rgba(243, 244, 246, 0.85) 55%, rgba(255, 255, 255, 0.94) 100%);"></div>
        </div>

        <div id="hero-content-parallax" class="parallax-bg relative z-10 max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 text-center" data-parallax-speed="-0.12" data-aos="zoom-in" data-aos-duration="1000">
            <span class="text-xs font-extrabold px-4 py-1.5 rounded-full uppercase tracking-wider mb-4 inline-block border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">Resmi & Tersertifikasi</span>
            <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight mb-6 leading-tight txt-hitam">
                Solusi Terbaik Perawatan Keluarga & Pelatihan Kerja Profesional
            </h1>
            <p class="text-base sm:text-lg mb-10 font-semibold txt-hitam">
                Layanan Daycare, Home Care Anak Usia Dini, Perawatan Lansia (Caregiver), serta Pelatihan Kerja siap cetak tenaga andal.
            </p>
            <div class="flex flex-col sm:flex-row justify-center gap-4">
                <a href="#layanan" class="px-8 py-3.5 rounded-xl transition btn-booking">Pesan Layanan</a>
                <a href="#lpk" class="px-8 py-3.5 rounded-xl transition btn-booking-abu">Daftar Pelatihan LPK</a>
            </div>
        </div>
    </header>

    <!-- Script Slider Background Otomatis -->
    <script>
        const slides = document.querySelectorAll('.hero-slide');
        let currentSlide = 0;
        const slideInterval = 4000;

        function nextSlide() {
            if (slides.length > 0) {
                slides[currentSlide].classList.remove('opacity-100');
                slides[currentSlide].classList.add('opacity-0');
                currentSlide = (currentSlide + 1) % slides.length;
                slides[currentSlide].classList.remove('opacity-0');
                slides[currentSlide].classList.add('opacity-100');
            }
        }
        if (slides.length > 0) {
            setInterval(nextSlide, slideInterval);
        }
    </script>

    <!-- ================= 4 PILAR LAYANAN UTAMA (HORIZONTAL SCROLLING) ================= -->
    <section id="layanan" class="relative" style="background-color: var(--p-white);">
        <div id="layanan-scroll-stage" class="lg:h-[220vh] relative">
            <div class="lg:sticky lg:top-20 lg:h-[calc(100vh-5rem)] flex flex-col justify-center py-16 lg:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 overflow-hidden">
                <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-10 lg:mb-8" data-aos="fade-up" data-aos-duration="800">
                    <div class="text-center md:text-left max-w-2xl">
                        <span class="font-extrabold text-xs uppercase tracking-wider px-3.5 py-1 rounded-full border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Horizontal Showcase</span>
                        <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight mt-2 mb-2 txt-hitam">Pilar Layanan Utama Kami</h2>
                        <p class="text-sm sm:text-base font-medium txt-hitam">Pilih layanan profesional yang dirancang khusus untuk memenuhi kebutuhan kasih sayang dan kesehatan keluarga Anda.</p>
                    </div>
                    <div class="hidden lg:flex items-center gap-3 text-xs font-extrabold txt-hitam">
                        <span>Gulir Horizontal</span>
                        <div class="w-32 h-2 rounded-full overflow-hidden border" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                            <div id="layanan-h-progress" class="h-full w-0 transition-[width] duration-75" style="background-color: var(--p-black);"></div>
                        </div>
                    </div>
                </div>

                <!-- Container Scroll Horisontal Mobile & Scroll-Driven Horizontal Desktop -->
                <div id="layanan-container" class="flex gap-4 md:gap-6 overflow-x-auto lg:overflow-visible snap-x snap-mandatory scrollbar-none pb-4 -mx-4 px-4 lg:mx-0 lg:px-0">
                    <div id="layanan-horizontal-track" class="flex gap-4 md:gap-6">
                        <!-- 1. PBK Daycare -->
                        <div data-aos="fade-up" data-aos-delay="100" class="w-[72vw] sm:w-[290px] md:w-[320px] lg:w-[340px] h-[420px] sm:h-[450px] snap-center relative rounded-3xl p-5 overflow-hidden bg-cover bg-center group transition hover:-translate-y-1 flex-shrink-0 flex flex-col justify-between border" style="background-image: url('assets/layanan/homecare-anak.jpg'); border-color: var(--p-light-gray);">
                            <div class="absolute inset-0" style="background: linear-gradient(to top, rgba(255, 255, 255, 0.96) 0%, rgba(243, 244, 246, 0.82) 55%, rgba(255, 255, 255, 0.25) 100%);"></div>
                            <div class="relative z-10 flex justify-between items-center">
                                <span class="text-[11px] font-extrabold px-3 py-1 rounded-full uppercase tracking-wider border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Daycare</span>
                            </div>
                            <div class="relative z-10 flex flex-col justify-end txt-hitam">
                                <h3 class="text-xl font-extrabold mb-1 tracking-tight txt-hitam">PBK Daycare</h3>
                                <p class="text-xs mb-3 line-clamp-2 font-semibold txt-hitam">
                                    Lingkungan aman, higienis, dan edukatif untuk buah hati Anda.
                                </p>
                                <div class="flex items-center space-x-1.5 text-[11px] font-bold mb-4 txt-hitam">
                                    <span>Penitipan Harian / Full Jam</span>
                                </div>
                                <a href="daycare.php" class="block text-center py-2.5 rounded-xl text-xs transition btn-booking">
                                    Klik untuk Detail & Booking
                                </a>
                            </div>
                        </div>

                        <!-- 2. PBK Babycare -->
                        <div data-aos="fade-up" data-aos-delay="200" class="w-[72vw] sm:w-[290px] md:w-[320px] lg:w-[340px] h-[420px] sm:h-[450px] snap-center relative rounded-3xl p-5 overflow-hidden bg-cover bg-center group transition hover:-translate-y-1 flex-shrink-0 flex flex-col justify-between border" style="background-image: url('assets/layanan/homecare-babycare.jpg'); border-color: var(--p-light-gray);">
                            <div class="absolute inset-0" style="background: linear-gradient(to top, rgba(255, 255, 255, 0.96) 0%, rgba(243, 244, 246, 0.82) 55%, rgba(255, 255, 255, 0.25) 100%);"></div>
                            <div class="relative z-10 flex justify-between items-center">
                                <span class="text-[11px] font-extrabold px-3 py-1 rounded-full uppercase tracking-wider border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Babycare</span>
                            </div>
                            <div class="relative z-10 flex flex-col justify-end txt-hitam">
                                <h3 class="text-xl font-extrabold mb-1 tracking-tight txt-hitam">PBK Babycare</h3>
                                <p class="text-xs mb-3 line-clamp-2 font-semibold txt-hitam">
                                    Perawatan khusus bayi baru lahir hingga balita dengan penuh kelembutan.
                                </p>
                                <div class="flex items-center space-x-1.5 text-[11px] font-bold mb-4 txt-hitam">
                                    <span>Perawatan Khusus Bayi</span>
                                </div>
                                <a href="babycare.php" class="block text-center py-2.5 rounded-xl text-xs transition btn-booking">
                                    Klik untuk Detail & Booking
                                </a>
                            </div>
                        </div>

                        <!-- 3. PBK Homecare -->
                        <div data-aos="fade-up" data-aos-delay="300" class="w-[72vw] sm:w-[290px] md:w-[320px] lg:w-[340px] h-[420px] sm:h-[450px] snap-center relative rounded-3xl p-5 overflow-hidden bg-cover bg-center group transition hover:-translate-y-1 flex-shrink-0 flex flex-col justify-between border" style="background-image: url('assets/layanan/homecare.jpg'); border-color: var(--p-light-gray);">
                            <div class="absolute inset-0" style="background: linear-gradient(to top, rgba(255, 255, 255, 0.96) 0%, rgba(243, 244, 246, 0.82) 55%, rgba(255, 255, 255, 0.25) 100%);"></div>
                            <div class="relative z-10 flex justify-between items-center">
                                <span class="text-[11px] font-extrabold px-3 py-1 rounded-full uppercase tracking-wider border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Homecare</span>
                            </div>
                            <div class="relative z-10 flex flex-col justify-end txt-hitam">
                                <h3 class="text-xl font-extrabold mb-1 tracking-tight txt-hitam">PBK Homecare</h3>
                                <p class="text-xs mb-3 line-clamp-2 font-semibold txt-hitam">
                                    Layanan kesehatan dan perawat privat yang didatangkan ke rumah.
                                </p>
                                <div class="flex items-center space-x-1.5 text-[11px] font-bold mb-4 txt-hitam">
                                    <span>Medis & Non-Medis</span>
                                </div>
                                <a href="homecare.php" class="block text-center py-2.5 rounded-xl text-xs transition btn-booking">
                                    Klik untuk Detail & Booking
                                </a>
                            </div>
                        </div>

                        <!-- 4. PBK Caregiver -->
                        <div data-aos="fade-up" data-aos-delay="400" class="w-[72vw] sm:w-[290px] md:w-[320px] lg:w-[340px] h-[420px] sm:h-[450px] snap-center relative rounded-3xl p-5 overflow-hidden bg-cover bg-center group transition hover:-translate-y-1 flex-shrink-0 flex flex-col justify-between border" style="background-image: url('assets/layanan/homecare-lansia.jpg'); border-color: var(--p-light-gray);">
                            <div class="absolute inset-0" style="background: linear-gradient(to top, rgba(255, 255, 255, 0.96) 0%, rgba(243, 244, 246, 0.82) 55%, rgba(255, 255, 255, 0.25) 100%);"></div>
                            <div class="relative z-10 flex justify-between items-center">
                                <span class="text-[11px] font-extrabold px-3 py-1 rounded-full uppercase tracking-wider border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Caregiver</span>
                            </div>
                            <div class="relative z-10 flex flex-col justify-end txt-hitam">
                                <h3 class="text-xl font-extrabold mb-1 tracking-tight txt-hitam">PBK Caregiver</h3>
                                <p class="text-xs mb-3 line-clamp-2 font-semibold txt-hitam">
                                    Pendampingan dan perawatan khusus lansia di rumah penuh kesabaran.
                                </p>
                                <div class="flex items-center space-x-1.5 text-[11px] font-bold mb-4 txt-hitam">
                                    <span>Live-in / Shift Jaga</span>
                                </div>
                                <a href="caregiver.php" class="block text-center py-2.5 rounded-xl text-xs transition btn-booking">
                                    Klik untuk Detail & Booking
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Indikator Titik (Dots) Khusus Tampilan Mobile & Tablet -->
                <div class="flex justify-center items-center space-x-2 mt-6 lg:hidden">
                    <span class="dot h-2 w-6 rounded-full transition-all duration-300" style="background-color: var(--p-black);"></span>
                    <span class="dot h-2 w-2 rounded-full transition-all duration-300" style="background-color: var(--p-light-gray);"></span>
                    <span class="dot h-2 w-2 rounded-full transition-all duration-300" style="background-color: var(--p-light-gray);"></span>
                    <span class="dot h-2 w-2 rounded-full transition-all duration-300" style="background-color: var(--p-light-gray);"></span>
                </div>
            </div>
        </div>
    </section>

    <!-- Script untuk Indikator Geser (Dots) -->
    <script>
    const container = document.getElementById('layanan-container');
    const dots = document.querySelectorAll('.dot');

    if (container && dots.length > 0) {
        container.addEventListener('scroll', () => {
            const scrollLeft = container.scrollLeft;
            const card = container.querySelector('.w-\\[72vw\\]');
            const cardWidth = card ? card.offsetWidth + 16 : 280;
            const index = Math.min(dots.length - 1, Math.max(0, Math.round(scrollLeft / cardWidth)));

            dots.forEach((dot, i) => {
                if (i === index) {
                    dot.classList.remove('w-2');
                    dot.classList.add('w-6');
                    dot.style.backgroundColor = 'var(--p-black)';
                } else {
                    dot.classList.remove('w-6');
                    dot.classList.add('w-2');
                    dot.style.backgroundColor = 'var(--p-light-gray)';
                }
            });
        });
    }
    </script>

    <!-- ================= SECTION PEGAWAI LPK ================= -->
    <section id="pegawai-lpk" class="mt-16 py-8 overflow-hidden" data-aos="fade-up" data-aos-duration="1000">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="mb-8 flex flex-col items-center justify-center gap-4 text-center">
                <div>
                    <h3 class="text-2xl md:text-3xl font-extrabold txt-hitam">Daftar Talenta & Pegawai LPK</h3>
                    <p class="text-sm mt-1 font-medium txt-hitam">Pilih tenaga profesional bersertifikat kami yang siap bertugas. (Klik kartu untuk melihat detail & booking)</p>
                </div>

                <div id="sliderControlWrapper" class="hidden flex-wrap items-center justify-center gap-2">
                    <button id="togglePlayBtn" class="flex items-center space-x-2 px-4 py-2 rounded-full text-xs font-extrabold transition border cursor-pointer txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                        <svg id="playPauseIcon" class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                            <path id="iconSvgPath" d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/>
                        </svg>
                        <span id="playPauseText">Jeda Geser</span>
                    </button>
                </div>

                <!-- MENU FILTER BERDASARKAN JAM KERJA -->
                <div id="filterJamKerjaContainer" class="flex flex-wrap items-center justify-center gap-2 mt-2">
                    <button data-filter="all" class="filter-btn active-filter px-4 py-1.5 rounded-full text-xs font-extrabold transition cursor-pointer border" style="background-color: var(--p-black); color: var(--p-white); border-color: var(--p-black);">Semua Jam Kerja</button>
                    <button data-filter="Shift Pagi" class="filter-btn border px-4 py-1.5 rounded-full text-xs font-extrabold transition cursor-pointer txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Shift Pagi</button>
                    <button data-filter="Shift Siang" class="filter-btn border px-4 py-1.5 rounded-full text-xs font-extrabold transition cursor-pointer txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Shift Siang</button>
                    <button data-filter="Shift Malam" class="filter-btn border px-4 py-1.5 rounded-full text-xs font-extrabold transition cursor-pointer txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Shift Malam</button>
                    <button data-filter="Full Time" class="filter-btn border px-4 py-1.5 rounded-full text-xs font-extrabold transition cursor-pointer txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Full Time</button>
                    <button data-filter="Live-in" class="filter-btn border px-4 py-1.5 rounded-full text-xs font-extrabold transition cursor-pointer txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Live-in</button>
                </div>
            </div>

            <?php
            $query_pekerja = "SELECT * FROM `pekerja` ORDER BY id DESC";
            $result_pekerja = mysqli_query($conn, $query_pekerja);
            ?>

            <?php if ($result_pekerja && mysqli_num_rows($result_pekerja) > 0): ?>
            <div class="relative overflow-hidden py-2">
                <div class="flex overflow-x-auto gap-6 pb-6 pt-2 snap-x snap-mandatory scroll-smooth no-scrollbar justify-start md:justify-center" id="pekerjaSlider">
                    <?php while ($row = mysqli_fetch_assoc($result_pekerja)): ?>
                    <div class="relative min-w-[220px] sm:min-w-[240px] md:min-w-[260px] max-w-[260px] h-[360px] rounded-2xl overflow-hidden border flex flex-col justify-between p-4 group cursor-pointer pekerja-card flex-shrink-0 transition-all duration-300 hover:-translate-y-1"
                         style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);"
                         data-foto="<?= htmlspecialchars($row['foto']); ?>"
                         data-nama="<?= htmlspecialchars($row['nama_lengkap']); ?>"
                         data-spesialisasi="<?= htmlspecialchars($row['spesialisasi']); ?>"
                         data-jamkerja="<?= htmlspecialchars($row['jam_kerja']); ?>">
                        
                        <div class="absolute inset-0 z-0 overflow-hidden">
                            <img src="<?= htmlspecialchars($row['foto']); ?>" alt="<?= htmlspecialchars($row['nama_lengkap']); ?>" class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
                        </div>

                        <div class="absolute inset-0 z-10" style="background: linear-gradient(to top, rgba(255, 255, 255, 0.96) 0%, rgba(243, 244, 246, 0.78) 55%, rgba(255, 255, 255, 0.2) 100%);"></div>

                        <div class="relative z-20 flex justify-between items-start w-full gap-2">
                            <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full uppercase tracking-wider truncate max-w-[120px] border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                                <?= htmlspecialchars($row['spesialisasi']); ?>
                            </span>

                            <?php if ($row['status_pekerja'] == 'Tersedia'): ?>
                                <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full whitespace-nowrap" style="background-color: var(--p-black); color: var(--p-white);">Tersedia</span>
                            <?php else: ?>
                                <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-full whitespace-nowrap border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Bertugas</span>
                            <?php endif; ?>
                        </div>

                        <div class="relative z-20 space-y-1.5 w-full pb-1 txt-hitam">
                            <h4 class="font-extrabold text-base leading-tight line-clamp-2 txt-hitam">
                                <?= htmlspecialchars($row['nama_lengkap']); ?>
                            </h4>
                            <p class="text-[11px] font-bold txt-hitam">⏰ <?= htmlspecialchars($row['jam_kerja']); ?></p>
                            <span class="inline-block px-2.5 py-1 rounded-lg text-[10px] font-extrabold btn-booking">Klik untuk Detail & Booking</span>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
            <?php else: ?>
                <div class="text-center py-8 rounded-2xl border font-bold txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                    Belum ada data pegawai/talenta yang tersedia di database.
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Modal Pop-up Pekerja -->
    <div id="photoModal" class="fixed inset-0 z-50 hidden backdrop-blur-sm flex items-center justify-center p-4" style="background-color: rgba(17, 17, 17, 0.55);">
        <div class="rounded-3xl overflow-hidden max-w-sm w-full relative transform transition-all border" style="background-color: var(--p-white); border-color: var(--p-light-gray);" onclick="event.stopPropagation()">
            <button onclick="closeModal()" class="absolute top-3 right-3 z-30 w-8 h-8 rounded-full flex items-center justify-center font-extrabold text-sm transition cursor-pointer" style="background-color: var(--p-black); color: var(--p-white);">✕</button>
            
            <div class="relative w-full h-64" style="background-color: var(--p-light-gray);">
                <img id="modalImg" src="" alt="Foto Pekerja" class="w-full h-full object-cover">
                <div class="absolute inset-0" style="background: linear-gradient(to top, rgba(255, 255, 255, 0.75), transparent);"></div>
            </div>

            <div class="p-6 space-y-4 text-center" style="background-color: var(--p-white);">
                <div>
                    <span id="modalSpesialisasi" class="inline-block text-xs font-extrabold px-3 py-1 rounded-full uppercase tracking-wider mb-2 border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);"></span>
                    <h3 id="modalNama" class="text-xl font-extrabold leading-tight txt-hitam"></h3>
                    <p class="text-xs mt-1 font-medium txt-hitam">Silakan hubungi admin LPK untuk informasi ketersediaan dan proses booking talenta ini.</p>
                </div>
                
                <a id="modalWaBtn" href="#" target="_blank" class="block w-full text-sm py-3 rounded-xl transition text-center btn-booking">
                    Hubungi / Booking via WhatsApp
                </a>
            </div>
        </div>
    </div>

    <!-- Script Slider Cerdas (Tanpa Duplikasi Jika Data Sedikit) -->
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const slider = document.getElementById('pekerjaSlider');
        const togglePlayBtn = document.getElementById('togglePlayBtn');
        const sliderControlWrapper = document.getElementById('sliderControlWrapper');
        const iconSvgPath = document.getElementById('iconSvgPath');
        const playPauseText = document.getElementById('playPauseText');
        const filterButtons = document.querySelectorAll('.filter-btn');

        let isPlaying = true;
        let scrollAnimationId;

        function checkSliderOverflow() {
            if (!slider) return;
            
            const visibleCards = Array.from(slider.querySelectorAll('.pekerja-card')).filter(card => card.style.display !== 'none');
            const isOverflowing = slider.scrollWidth > slider.clientWidth;

            if (isOverflowing && visibleCards.length > 1) {
                if (sliderControlWrapper) sliderControlWrapper.style.display = 'flex';
                slider.classList.remove('justify-center');
                slider.classList.add('justify-start');
            } else {
                if (sliderControlWrapper) sliderControlWrapper.style.display = 'none';
                if (scrollAnimationId) cancelAnimationFrame(scrollAnimationId);
                slider.classList.remove('justify-start');
                slider.classList.add('justify-center');
            }
        }

        if (slider) {
            function stepScroll() {
                const visibleCards = Array.from(slider.querySelectorAll('.pekerja-card')).filter(card => card.style.display !== 'none');
                const isOverflowing = slider.scrollWidth > slider.clientWidth;

                if (isPlaying && isOverflowing && visibleCards.length > 1) {
                    slider.scrollLeft += 1.2;
                    if (slider.scrollLeft >= (slider.scrollWidth - slider.clientWidth)) {
                        slider.scrollLeft = 0;
                    }
                }
                scrollAnimationId = requestAnimationFrame(stepScroll);
            }

            scrollAnimationId = requestAnimationFrame(stepScroll);

            slider.addEventListener('mouseenter', () => { if (isPlaying) cancelAnimationFrame(scrollAnimationId); });
            slider.addEventListener('mouseleave', () => { 
                const visibleCards = Array.from(slider.querySelectorAll('.pekerja-card')).filter(card => card.style.display !== 'none');
                if (isPlaying && slider.scrollWidth > slider.clientWidth && visibleCards.length > 1) {
                    scrollAnimationId = requestAnimationFrame(stepScroll); 
                }
            });

            if (togglePlayBtn) {
                togglePlayBtn.addEventListener('click', function () {
                    isPlaying = !isPlaying;
                    if (isPlaying) {
                        iconSvgPath.setAttribute('d', 'M6 19h4V5H6v14zm8-14v14h4V5h-4z');
                        playPauseText.textContent = 'Jeda Geser';
                        scrollAnimationId = requestAnimationFrame(stepScroll);
                    } else {
                        iconSvgPath.setAttribute('d', 'M8 5v14l11-7z');
                        playPauseText.textContent = 'Lanjut Geser';
                        cancelAnimationFrame(scrollAnimationId);
                    }
                });
            }

            filterButtons.forEach(btn => {
                btn.addEventListener('click', function() {
                    filterButtons.forEach(b => {
                        b.style.backgroundColor = 'var(--p-light-gray)';
                        b.style.color = 'var(--p-black)';
                    });
                    this.style.backgroundColor = 'var(--p-black)';
                    this.style.color = 'var(--p-white)';

                    const filterValue = this.getAttribute('data-filter');
                    const cards = slider.querySelectorAll('.pekerja-card');

                    cards.forEach(card => {
                        const jamKerjaCard = card.getAttribute('data-jamkerja');
                        if (filterValue === 'all' || jamKerjaCard.includes(filterValue)) {
                            card.style.display = '';
                        } else {
                            card.style.display = 'none';
                        }
                    });

                    slider.scrollLeft = 0;
                    setTimeout(checkSliderOverflow, 50);
                });
            });

            window.addEventListener('load', checkSliderOverflow);
            window.addEventListener('resize', checkSliderOverflow);
            setTimeout(checkSliderOverflow, 100);
        }

        const modal = document.getElementById('photoModal');
        const modalImg = document.getElementById('modalImg');
        const modalNama = document.getElementById('modalNama');
        const modalSpesialisasi = document.getElementById('modalSpesialisasi');
        const modalWaBtn = document.getElementById('modalWaBtn');

        if (slider) {
            slider.addEventListener('click', function (e) {
                const card = e.target.closest('.pekerja-card');
                if (!card) return;

                const foto = card.getAttribute('data-foto');
                const nama = card.getAttribute('data-nama');
                const spesialisasi = card.getAttribute('data-spesialisasi');

                modalImg.src = foto;
                modalNama.textContent = nama;
                modalSpesialisasi.textContent = spesialisasi;

                const nomorWaAdmin = '6285199274269';
                const pesanWa = `Halo Admin LPK, saya tertarik untuk booking talenta atas nama *${nama}* (${spesialisasi}). Mohon informasi lebih lanjut.`;
                modalWaBtn.href = `https://wa.me/${nomorWaAdmin}?text=${encodeURIComponent(pesanWa)}`;

                modal.classList.remove('hidden');
            });
        }

        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
        }
    });

    function closeModal() {
        const modal = document.getElementById('photoModal');
        if (modal) modal.classList.add('hidden');
    }
    </script>

    <!-- ================= SECTION PROGRAM LPK (PINNED SECTION ON DESKTOP) ================= -->
    <section id="lpk" class="py-12 sm:py-16 border-y overflow-x-clip" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);" data-aos="fade-up" data-aos-duration="1000">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            
            <!-- Indikator Slide & Petunjuk Geser (Hanya tampil di Mobile) -->
            <div class="flex flex-col items-center justify-center mb-4 lg:hidden">
                <span class="text-xs font-bold px-3 py-1 rounded-full mb-2 inline-flex items-center gap-1 border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                    👉 Geser atau tunggu untuk melihat info lainnya
                </span>
                <div class="flex space-x-2" id="sliderDots">
                    <button type="button" onclick="scrollToSlide(0)" class="w-6 h-2 rounded-full transition-all duration-300 dot-indicator cursor-pointer" style="background-color: var(--p-black);" aria-label="Slide 1"></button>
                    <button type="button" onclick="scrollToSlide(1)" class="w-2 h-2 rounded-full transition-all duration-300 dot-indicator cursor-pointer" style="background-color: var(--p-white);" aria-label="Slide 2"></button>
                </div>
            </div>

            <!-- Container Slider Mobile / Pinned Grid Desktop -->
            <div id="lpkSlider" class="flex lg:grid lg:grid-cols-2 gap-6 lg:gap-12 items-start overflow-x-auto lg:overflow-visible snap-x snap-mandatory scroll-smooth pb-4 lg:pb-0 scrollbar-none">
                
                <!-- SISI KANAN (Status Pendaftaran) - Ditempatkan PERTAMA di Mobile -->
                <div class="w-full flex-shrink-0 snap-center lg:w-auto rounded-3xl p-8 relative overflow-hidden bg-cover bg-center flex flex-col justify-between order-1 lg:order-2 min-h-[460px] border" style="background-image: url('assets/img/daftar.jpg'); color: var(--p-black); border-color: var(--p-white);" data-aos="fade-left" data-aos-duration="1000">
                    <div class="absolute inset-0 backdrop-blur-[2px]" style="background-color: rgba(255, 255, 255, 0.92);"></div>

                    <div class="relative z-10 flex flex-col h-full justify-between space-y-6">
                        <div>
                            <div class="flex justify-between items-center mb-2">
                                <h3 class="text-2xl font-extrabold txt-hitam">Status Pendaftaran</h3>
                                <span class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wide border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                                    <?php echo htmlspecialchars($status_teks); ?>
                                </span>
                            </div>

                            <div class="font-extrabold text-sm mb-4 txt-hitam">
                                📢 <?php echo htmlspecialchars($gelombang); ?>
                            </div>

                            <p class="text-sm mb-6 font-medium txt-hitam">
                                <?php echo $is_aktif ? 'Amankan kursi pelatihan Anda sekarang di LPK Bhakti Kencana Cianjur. Kuota kelas terbatas setiap sesinya.' : 'Mohon maaf, gelombang pendaftaran saat ini sedang ditutup. Silakan pantau informasi berkala.'; ?>
                            </p>

                            <ul class="space-y-3 text-sm mb-6 font-semibold txt-hitam">
                                <li>📍 <strong>Lokasi:</strong> <?php echo htmlspecialchars($lokasi); ?></li>
                                <li>🎓 <strong>Program:</strong> <?php echo htmlspecialchars($program); ?></li>
                                <li>📞 <strong>Hotline Panitia:</strong> <?php echo htmlspecialchars($telepon_panitia); ?></li>
                            </ul>
                        </div>

                        <!-- Tombol Aksi Utama -->
                        <div class="space-y-2 mt-4">
                            <div class="grid grid-cols-2 gap-2">
                                <?php if ($is_aktif): ?>
                                    <a href="pendaftaran.php" class="px-4 py-2.5 rounded-xl transition text-center text-xs sm:text-sm flex items-center justify-center btn-booking">
                                        Daftar Sekarang
                                    </a>

                                    <a href="https://lpkpbk.my.id/login-peserta.php" class="px-4 py-2.5 rounded-xl transition text-center text-xs sm:text-sm flex items-center justify-center btn-booking-abu">
                                        Sudah Punya Akun? Masuk
                                    </a>
                                <?php else: ?>
                                    <button disabled class="col-span-2 font-extrabold px-4 py-2.5 rounded-xl cursor-not-allowed text-center text-xs sm:text-sm border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                                        Pendaftaran Ditutup Sementara
                                    </button>
                                <?php endif; ?>

                                <button onclick="openCheckModal()" class="col-span-2 px-4 py-2.5 rounded-xl transition flex items-center justify-center gap-2 cursor-pointer text-xs sm:text-sm btn-booking">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                    </svg>
                                    Cek Data Peserta
                                </button>
                            </div>

                            <?php if ($is_aktif): ?>
                                <a href="https://wa.me/<?php echo $formatted_phone; ?>?text=Halo,%20saya%20ingin%20tanya%20jadwal%20pendaftaran%20<?php echo urlencode($gelombang); ?>%20LPK%20Bhakti%20Kencana%20Cianjur" target="_blank" class="block text-center py-2.5 rounded-xl transition text-xs sm:text-sm w-full btn-booking">
                                    Hubungi Panitia Pendaftaran
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- SISI KIRI (Pinned Section Informasi Program LPK) - Ditempatkan KEDUA di Mobile -->
                <div class="w-full flex-shrink-0 snap-center lg:w-auto lg:sticky lg:top-28 p-6 lg:p-6 rounded-3xl border flex flex-col justify-between order-2 lg:order-1" style="background-color: var(--p-white); border-color: var(--p-white);" data-aos="fade-right" data-aos-duration="1000">
                    <div>
                        <span class="font-extrabold text-sm uppercase tracking-wider px-3 py-1 rounded-full border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Pendidikan & Pelatihan</span>
                        <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight mt-3 mb-6 txt-hitam">Program LPK Bhakti Kencana Cianjur</h2>
                        <p class="leading-relaxed mb-6 font-medium txt-hitam">
                            Kami mencetak tenaga kerja profesional, terampil, dan berakhlak mulia yang siap disalurkan ke dunia kerja formal maupun mandiri di bidang perawatan keluarga.
                        </p>
                        <div class="space-y-4 mb-4">
                            <div class="flex items-start space-x-3">
                                <div class="rounded-full w-6 h-6 flex items-center justify-center text-xs font-extrabold mt-1 flex-shrink-0" style="background-color: var(--p-black); color: var(--p-white);">✓</div>
                                <div>
                                    <h4 class="font-extrabold txt-hitam">Kurikulum Berstandar Industri</h4>
                                    <p class="text-sm font-medium txt-hitam">Materi praktik langsung dan teori terpadu sesuai kebutuhan pasar kerja saat ini.</p>
                                </div>
                            </div>
                            <div class="flex items-start space-x-3">
                                <div class="rounded-full w-6 h-6 flex items-center justify-center text-xs font-extrabold mt-1 flex-shrink-0" style="background-color: var(--p-black); color: var(--p-white);">✓</div>
                                <div>
                                    <h4 class="font-extrabold txt-hitam">Sertifikasi Resmi</h4>
                                    <p class="text-sm font-medium txt-hitam">Lulusan mendapatkan sertifikat resmi LPK yang diakui dan siap pakai.</p>
                                </div>
                            </div>
                            <div class="flex items-start space-x-3">
                                <div class="rounded-full w-6 h-6 flex items-center justify-center text-xs font-extrabold mt-1 flex-shrink-0" style="background-color: var(--p-black); color: var(--p-white);">✓</div>
                                <div>
                                    <h4 class="font-extrabold txt-hitam">Penyaluran Kerja & Konsultasi</h4>
                                    <p class="text-sm font-medium txt-hitam">Dukungan penuh penempatan kerja serta pendampingan karier bagi peserta didik.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </section>

    <!-- Skrip JavaScript Slider & Indikator -->
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const slider = document.getElementById('lpkSlider');
            const dots = document.querySelectorAll('.dot-indicator');
            let currentSlide = 0;
            let autoSlideInterval;

            function updateDots(index) {
                dots.forEach((dot, i) => {
                    if (i === index) {
                        dot.classList.remove('w-2');
                        dot.classList.add('w-6');
                        dot.style.backgroundColor = 'var(--p-black)';
                    } else {
                        dot.classList.remove('w-6');
                        dot.classList.add('w-2');
                        dot.style.backgroundColor = 'var(--p-white)';
                    }
                });
            }

            window.scrollToSlide = function(index) {
                if (window.innerWidth < 1024 && slider) {
                    const targetChild = slider.children[index];
                    if (targetChild) {
                        slider.scrollTo({
                            left: targetChild.offsetLeft - slider.offsetLeft,
                            behavior: 'smooth'
                        });
                        currentSlide = index;
                        updateDots(index);
                    }
                }
            };

            function startAutoSlide() {
                autoSlideInterval = setInterval(() => {
                    if (window.innerWidth < 1024) {
                        currentSlide = (currentSlide + 1) % 2;
                        scrollToSlide(currentSlide);
                    }
                }, 4000);
            }

            function stopAutoSlide() {
                clearInterval(autoSlideInterval);
            }

            if (slider) {
                let scrollTimeout;
                slider.addEventListener('scroll', () => {
                    if (window.innerWidth < 1024) {
                        clearTimeout(scrollTimeout);
                        scrollTimeout = setTimeout(() => {
                            const scrollPosition = slider.scrollLeft;
                            const firstChildWidth = slider.children[0].clientWidth;
                            const index = Math.round(scrollPosition / firstChildWidth);
                            if (index >= 0 && index < 2 && index !== currentSlide) {
                                currentSlide = index;
                                updateDots(index);
                            }
                        }, 50);
                    }
                }, { passive: true });

                slider.addEventListener('touchstart', stopAutoSlide, { passive: true });
                slider.addEventListener('mouseenter', stopAutoSlide);
            }

            startAutoSlide();
        });
    </script>

    <!-- Modal Cek Data Peserta -->
    <div id="checkModal" class="fixed inset-0 z-50 flex items-center justify-center backdrop-blur-sm hidden" style="background-color: rgba(17, 17, 17, 0.55);">
        <div class="rounded-2xl w-full max-w-lg mx-4 overflow-hidden transform transition-all border" style="background-color: var(--p-white); border-color: var(--p-light-gray);">
            <div class="px-6 py-4 flex justify-between items-center border-b txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                <h3 class="font-extrabold text-lg">Cek Status & Download Sertifikat</h3>
                <button onclick="closeCheckModal()" class="hover:opacity-75 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-sm font-extrabold mb-1 txt-hitam">Masukkan Nama Lengkap atau NIK</label>
                    <div class="flex gap-2">
                        <input type="text" id="keyword" placeholder="Contoh: Kori / 320307..." class="w-full px-4 py-2.5 border rounded-xl focus:outline-none font-medium txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                        <button onclick="searchData()" id="searchBtn" class="px-5 py-2.5 rounded-xl transition cursor-pointer btn-booking">Cari</button>
                    </div>
                </div>

                <div id="resultContainer" class="hidden mt-4 border-t pt-4 max-h-80 overflow-y-auto" style="border-color: var(--p-light-gray);"></div>
            </div>
        </div>
    </div>

    <!-- Script Modal & AJAX Pencarian dengan Animasi Download 0-100% dan Tombol Enter -->
    <script>
        function openCheckModal() { 
            document.getElementById('checkModal').classList.remove('hidden'); 
            setTimeout(() => {
                const inputKeyword = document.getElementById('keyword');
                if (inputKeyword) inputKeyword.focus();
            }, 100);
        }

        function closeCheckModal() {
            document.getElementById('checkModal').classList.add('hidden');
            document.getElementById('resultContainer').classList.add('hidden');
            document.getElementById('keyword').value = '';
        }

        function searchData() {
            const keywordInput = document.getElementById('keyword');
            if (!keywordInput) return;
            
            const keyword = keywordInput.value.trim();
            const resultContainer = document.getElementById('resultContainer');
            
            if (!keyword) {
                alert('Silakan masukkan Nama atau NIK terlebih dahulu!');
                return;
            }

            resultContainer.innerHTML = '<p class="text-center py-4 font-extrabold txt-hitam">Mencari data...</p>';
            resultContainer.classList.remove('hidden');

            fetch('?ajax_cari=1&keyword=' + encodeURIComponent(keyword))
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        let html = '';
                        data.data.forEach((item, index) => {
                            let downloadButton = '';
                            
                            if (item.sertifikat && item.sertifikat.trim() !== "" && item.sertifikat !== "null" && item.sertifikat !== "-") {
                                downloadButton = `
                                    <div class="mt-3 pt-3 border-t" style="border-color: var(--p-light-gray);">
                                        <button type="button" id="dl-btn-${index}" onclick="triggerDownload(this, 'assets/uploads/${item.sertifikat}')" class="relative overflow-hidden w-full sm:w-auto inline-flex items-center justify-center space-x-2 text-xs px-5 py-2.5 rounded-xl transition cursor-pointer btn-booking">
                                            <span id="dl-progress-${index}" class="absolute left-0 top-0 bottom-0 w-0 transition-all duration-150 z-0" style="background-color: var(--p-light-gray);"></span>
                                            <span id="dl-text-${index}" class="relative z-10 inline-flex items-center space-x-1.5">
                                                <span>🏆</span>
                                                <span>Download Sertifikat</span>
                                            </span>
                                        </button>
                                    </div>
                                `;
                            } else {
                                downloadButton = `
                                    <div class="mt-3 pt-3 border-t" style="border-color: var(--p-light-gray);">
                                        <span class="text-xs font-extrabold txt-hitam">⚠️ Sertifikat belum diterbitkan / diunggah admin.</span>
                                    </div>
                                `;
                            }

                            html += `
                                <div class="p-4 rounded-xl border space-y-2 mb-3" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                                    <div class="flex justify-between items-center">
                                        <span class="font-extrabold txt-hitam">${item.nama_lengkap}</span>
                                        <span class="px-3 py-1 text-xs font-extrabold rounded-full" style="background-color: var(--p-black); color: var(--p-white);">${item.status}</span>
                                    </div>
                                    <div class="text-sm space-y-1 font-semibold txt-hitam">
                                        <p><strong>NIK:</strong> ${item.nik || '-'}</p>
                                        <p><strong>Telepon:</strong> ${item.telepon}</p>
                                        <p><strong>Program:</strong> ${item.program_pilihan}</p>
                                        <p><strong>Tanggal Daftar:</strong> ${item.tanggal_daftar}</p>
                                    </div>
                                    ${downloadButton}
                                </div>
                            `;
                        });
                        resultContainer.innerHTML = html;
                    } else {
                        resultContainer.innerHTML = `<div class="text-center py-4 font-extrabold txt-hitam">${data.message}</div>`;
                    }
                })
                .catch(error => {
                    resultContainer.innerHTML = `<div class="text-center py-4 font-extrabold txt-hitam">Terjadi kesalahan pada server.</div>`;
                });
        }

        function triggerDownload(buttonElement, fileUrl) {
            if (buttonElement.classList.contains('downloading') || buttonElement.classList.contains('completed')) {
                return;
            }
            buttonElement.classList.add('downloading');

            const btnId = buttonElement.id.replace('dl-btn-', '');
            const progressBar = document.getElementById(`dl-progress-${btnId}`);
            const textLabel = document.getElementById(`dl-text-${btnId}`);

            if (!progressBar || !textLabel) return;

            let progress = 0;
            const totalDuration = 1500;
            const intervalTime = 30;
            const increment = (100 / (totalDuration / intervalTime));

            const downloadTimer = setInterval(() => {
                progress += increment;
                
                if (progress >= 100) {
                    progress = 100;
                    clearInterval(downloadTimer);

                    progressBar.style.width = '100%';
                    progressBar.className = "absolute left-0 top-0 bottom-0 w-full transition-all duration-300 z-0";
                    progressBar.style.backgroundColor = "var(--p-light-gray)";
                    textLabel.innerHTML = `<span>✅</span><span>Unduhan Selesai!</span>`;
                    buttonElement.classList.remove('downloading');
                    buttonElement.classList.add('completed');

                    const hiddenAnchor = document.createElement('a');
                    hiddenAnchor.href = fileUrl;
                    hiddenAnchor.download = '';
                    document.body.appendChild(hiddenAnchor);
                    hiddenAnchor.click();
                    document.body.removeChild(hiddenAnchor);

                    setTimeout(() => {
                        progressBar.style.width = '0%';
                        progressBar.className = "absolute left-0 top-0 bottom-0 w-0 transition-all duration-150 z-0";
                        textLabel.innerHTML = `<span>🏆</span><span>Download Sertifikat</span>`;
                        buttonElement.classList.remove('completed');
                    }, 3000);

                } else {
                    progressBar.style.width = progress + '%';
                    const currentPercent = Math.floor(progress);
                    textLabel.innerHTML = `<span>⏳</span><span>Mengunduh... (${currentPercent}%)</span>`;
                }
            }, intervalTime);
        }

        document.addEventListener("DOMContentLoaded", function() {
            const inputKeyword = document.getElementById('keyword');
            if (inputKeyword) {
                inputKeyword.addEventListener("keypress", function(event) {
                    if (event.key === "Enter") {
                        event.preventDefault();
                        searchData();
                    }
                });
            }
        });
    </script>

    <!-- ================= SECTION KEUNGGULAN ================= -->
    <section id="keunggulan" class="py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 overflow-hidden" style="background-color: var(--p-white);" data-aos="fade-up" data-aos-duration="1000">
        <div class="text-center max-w-2xl mx-auto mb-16" data-aos="fade-down" data-aos-duration="800">
            <span class="font-extrabold text-xs uppercase tracking-wider px-3.5 py-1.5 rounded-full border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">Mengapa Memilih Kami</span>
            <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight mt-3 mb-4 txt-hitam">Keunggulan LPK Bhakti Kencana</h2>
            <p class="text-sm sm:text-base font-medium txt-hitam">Komitmen kami dalam memberikan standar pelayanan dan pelatihan terbaik bagi masyarakat Cianjur dan sekitarnya.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 sm:gap-8">
            <div data-aos="zoom-in" data-aos-delay="100" class="p-8 rounded-2xl border text-center hover:-translate-y-1.5 transition-all duration-300 group" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-6 transition-colors duration-300 border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">🛡️</div>
                <h3 class="text-base font-extrabold mb-2 txt-hitam">Resmi & Tersertifikasi</h3>
                <p class="text-xs sm:text-sm leading-relaxed font-medium txt-hitam">Lembaga berbadan hukum resmi dengan instruktur berpengalaman dan kurikulum tervalidasi.</p>
            </div>

            <div data-aos="zoom-in" data-aos-delay="200" class="p-8 rounded-2xl border text-center hover:-translate-y-1.5 transition-all duration-300 group" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-6 transition-colors duration-300 border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">🤝</div>
                <h3 class="text-base font-extrabold mb-2 txt-hitam">Terpercaya & Beretika</h3>
                <p class="text-xs sm:text-sm leading-relaxed font-medium txt-hitam">Pengasuh dan perawat melalui proses seleksi ketat dengan menjunjung tinggi nilai moral dan empati.</p>
            </div>

            <div data-aos="zoom-in" data-aos-delay="300" class="p-8 rounded-2xl border text-center hover:-translate-y-1.5 transition-all duration-300 group" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-6 transition-colors duration-300 border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">💬</div>
                <h3 class="text-base font-extrabold mb-2 txt-hitam">Konsultasi 24 Jam</h3>
                <p class="text-xs sm:text-sm leading-relaxed font-medium txt-hitam">Dilengkapi Asisten AI CIKA dan Admin tanggap darurat yang siap membantu kapan saja.</p>
            </div>

            <div data-aos="zoom-in" data-aos-delay="400" class="p-8 rounded-2xl border text-center hover:-translate-y-1.5 transition-all duration-300 group" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-2xl mx-auto mb-6 transition-colors duration-300 border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">⭐</div>
                <h3 class="text-base font-extrabold mb-2 txt-hitam">Garansi & Keamanan</h3>
                <p class="text-xs sm:text-sm leading-relaxed font-medium txt-hitam">Proses administrasi transparan, aman, serta memiliki pendampingan penuh bagi klien maupun pekerja.</p>
            </div>
        </div>
    </section>

    <!-- ================= SECTION TESTIMONI ================= -->
    <section id="testimoni" class="py-20 overflow-hidden border-y" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);" data-aos="fade-up" data-aos-duration="1000">
        <div class="text-center max-w-2xl mx-auto mb-14 px-4" data-aos="fade-down" data-aos-duration="800">
            <span class="font-extrabold text-xs uppercase tracking-wider px-3.5 py-1.5 rounded-full border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">Testimoni & Ulasan</span>
            <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight mt-3 mb-4 txt-hitam">Apa Kata Keluarga di Cianjur Tentang Kami?</h2>
            <p class="text-sm sm:text-base mb-6 font-medium txt-hitam">Kepuasan dan kenyamanan Anda adalah prioritas utama pelayanan LPK Bhakti Kencana.</p>
            
            <button onclick="openPublicTestiModal()" class="text-xs sm:text-sm px-6 py-3 rounded-xl transition inline-flex items-center gap-2 cursor-pointer btn-booking">
                <span>✍️ Tulis Testimoni Anda</span>
            </button>
        </div>

        <div class="relative w-full overflow-hidden">
            <div class="absolute left-0 top-0 bottom-0 w-16 sm:w-24 z-10 pointer-events-none" style="background: linear-gradient(to right, var(--p-light-gray), transparent);"></div>
            <div class="absolute right-0 top-0 bottom-0 w-16 sm:w-24 z-10 pointer-events-none" style="background: linear-gradient(to left, var(--p-light-gray), transparent);"></div>

            <div id="testimonial-track" class="flex space-x-6 py-4 px-4 w-max hover:[animation-play-state:paused]" style="animation: scrollMarquee 40s linear infinite;">
                <?php
                // Ambil data testimoni yang aktif dari database
                $query_testi = "SELECT * FROM testimoni WHERE status = 'Aktif' ORDER BY id DESC";
                $result_public_testi = $conn->query($query_testi);

                if ($result_public_testi && $result_public_testi->num_rows > 0):
                    while ($t = $result_public_testi->fetch_assoc()):
                        $foto_path = !empty($t['foto']) ? 'assets/uploads/' . $t['foto'] : 'https://images.unsplash.com/photo-1544005313-94ddf0286df2?w=100&h=100&fit=crop&crop=faces';
                ?>
                    <div class="w-[320px] sm:w-[360px] p-7 rounded-2xl border flex flex-col justify-between flex-shrink-0" style="background-color: var(--p-white); border-color: var(--p-white);">
                        <div>
                            <div class="flex text-sm mb-3 space-x-0.5 font-extrabold txt-hitam">
                                <?php for($i=0; $i < $t['rating']; $i++): ?><span>★</span><?php endfor; ?>
                            </div>
                            <p class="text-sm leading-relaxed italic mb-6 font-medium txt-hitam">"<?= htmlspecialchars($t['pesan']); ?>"</p>
                        </div>
                        <div class="flex items-center space-x-3 pt-4 border-t" style="border-color: var(--p-light-gray);">
                            <img src="<?= htmlspecialchars($foto_path); ?>" alt="<?= htmlspecialchars($t['nama']); ?>" class="w-11 h-11 rounded-full object-cover border" style="border-color: var(--p-black);">
                            <div>
                                <h4 class="font-extrabold text-sm txt-hitam"><?= htmlspecialchars($t['nama']); ?></h4>
                                <span class="text-xs font-semibold txt-hitam"><?= htmlspecialchars($t['pekerjaan_lokasi']); ?></span>
                            </div>
                        </div>
                    </div>
                <?php 
                    endwhile; 
                else:
                ?>
                    <p class="text-center py-4 font-bold txt-hitam">Belum ada ulasan testimoni yang tersedia.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ================= MODAL POPUP FORM TESTIMONI WARGA ================= -->
    <div id="publicTestiModal" class="fixed inset-0 z-50 hidden backdrop-blur-sm flex items-center justify-center p-4" style="background-color: rgba(17, 17, 17, 0.55);">
        <div class="rounded-3xl max-w-lg w-full overflow-hidden border" style="background-color: var(--p-white); border-color: var(--p-light-gray);" onclick="event.stopPropagation()">
            <div class="px-6 py-4 flex justify-between items-center border-b txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                <h3 class="font-extrabold text-lg">Kirim Ulasan / Testimoni Anda</h3>
                <button onclick="closePublicTestiModal()" class="text-xl font-bold cursor-pointer hover:opacity-75">&times;</button>
            </div>
            
            <form action="proses_testimoni.php" method="POST" enctype="multipart/form-data" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto">
                <div>
                    <label class="block text-xs font-extrabold mb-1 txt-hitam">Nama Lengkap *</label>
                    <input type="text" name="nama" required class="w-full border rounded-xl px-4 py-2.5 text-sm focus:outline-none font-medium txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);" placeholder="Contoh: Ibu Siti Nurhaliza">
                </div>

                <div>
                    <label class="block text-xs font-extrabold mb-1 txt-hitam">Pekerjaan / Wilayah Domisili *</label>
                    <input type="text" name="pekerjaan_lokasi" required class="w-full border rounded-xl px-4 py-2.5 text-sm focus:outline-none font-medium txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);" placeholder="Contoh: Warga Karangtengah, Cianjur">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-extrabold mb-1 txt-hitam">Rating Kepuasan *</label>
                        <select name="rating" required class="w-full border rounded-xl px-4 py-2.5 text-sm focus:outline-none font-bold txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                            <option value="5">★★★★★ (5 Bintang - Sangat Baik)</option>
                            <option value="4">★★★★☆ (4 Bintang - Baik)</option>
                            <option value="3">★★★☆☆ (3 Bintang - Cukup)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-extrabold mb-1 txt-hitam">Foto Profil / Wajah (Opsional)</label>
                        <input type="file" name="foto" accept="image/*" class="w-full border rounded-xl px-3 py-1.5 text-xs font-semibold txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-extrabold mb-1 txt-hitam">Pesan / Kesannya *</label>
                    <textarea name="pesan" rows="3" required class="w-full border rounded-xl px-4 py-2.5 text-sm focus:outline-none font-medium txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);" placeholder="Ceritakan pengalaman Anda menggunakan layanan LPK Bhakti Kencana..."></textarea>
                </div>

                <button type="submit" name="kirim_testimoni" class="w-full py-3 rounded-xl transition text-sm cursor-pointer btn-booking">Kirim Ulasan Sekarang</button>
            </form>
        </div>
    </div>

    <!-- SCRIPT PENDUKUNG MODAL TESTIMONI -->
    <script>
        const publicModal = document.getElementById('publicTestiModal');

        function openPublicTestiModal() {
            if(publicModal) {
                publicModal.classList.remove('hidden');
            }
        }

        function closePublicTestiModal() {
            if(publicModal) {
                publicModal.classList.add('hidden');
            }
        }
    </script>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const track = document.getElementById("testimonial-track");
            if (track) {
                track.innerHTML += track.innerHTML;
            }
        });
    </script>
    
    <!-- ================= PETA PERSEBARAN PELANGGAN ================= -->
    <section class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8" data-aos="fade-up" data-aos-duration="1000">
        <div class="border rounded-2xl p-6" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4 gap-2">
                <div>
                    <h2 class="text-base font-extrabold txt-hitam">🗺️ Peta Persebaran Pelanggan</h2>
                    <p class="text-xs font-medium txt-hitam">Visualisasi titik lokasi persebaran klien/pelanggan di seluruh wilayah.</p>
                </div>
                <div class="text-xs font-extrabold px-3 py-1 rounded-lg border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                    Total Titik Terpetakan: <?php echo count($pelanggan_markers); ?> Lokasi
                </div>
            </div>
            <div id="dashboardPersebaranMap" class="w-full h-96 rounded-xl border z-10" style="border-color: var(--p-white);"></div>
        </div>
    </section>

    <!-- Leaflet JS untuk Peta -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        const dashboardMap = L.map('dashboardPersebaranMap').setView([-6.8244, 107.1415], 10);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap'
        }).addTo(dashboardMap);

        const dataPelanggan = <?php echo json_encode($pelanggan_markers); ?>;

        if (dataPelanggan.length > 0) {
            let bounds = [];
            dataPelanggan.forEach(item => {
                if (item.koordinat) {
                    const coords = item.koordinat.split(',');
                    if (coords.length === 2) {
                        const lat = parseFloat(coords[0].trim());
                        const lng = parseFloat(coords[1].trim());

                        if (!isNaN(lat) && !isNaN(lng)) {
                            bounds.push([lat, lng]);

                            let popupContent = `
                                <div style="font-family: inherit; font-size: 12px; line-height: 1.4; color: #111111; background-color: #FFFFFF; border: 1px solid #111111; padding: 8px; border-radius: 10px;">
                                    <strong style="font-size: 14px; color: #111111; display: block; margin-bottom: 4px;">${item.nama_pelanggan}</strong>
                                    📍 <b>Alamat:</b> ${item.alamat || '-'}<br>
                                    📞 <b>Telepon:</b> ${item.telepon || '-'}<br>
                                    💼 <b>Layanan:</b> <span style="font-weight: 800;">${item.layanan_dipilih}</span><br>
                                    📅 <b>Mulai:</b> ${item.tanggal_mulai}<br>
                                    📌 <b>Status:</b> <span style="font-weight: 800;">${item.status}</span>
                                </div>
                            `;

                            L.marker([lat, lng]).addTo(dashboardMap)
                              .bindPopup(popupContent);
                        }
                    }
                }
            });

            if (bounds.length > 0) {
                dashboardMap.fitBounds(bounds, { padding: [50, 50], maxZoom: 14 });
            }
        }
    });
    </script>

    <!-- ================= SECTION KONTAK (PARALLAX ACCENT) ================= -->
    <section id="kontak" class="relative py-20 overflow-hidden border-t" style="background-color: var(--p-light-gray); color: var(--p-black); border-color: var(--p-light-gray);" data-aos="fade-up" data-aos-duration="1000">
        <div class="parallax-bg absolute -top-24 -right-24 w-96 h-96 rounded-full blur-3xl pointer-events-none" style="background-color: rgba(255, 255, 255, 0.7);" data-parallax-speed="-0.2"></div>
        <div class="parallax-bg absolute -bottom-24 -left-24 w-96 h-96 rounded-full blur-3xl pointer-events-none" style="background-color: rgba(255, 255, 255, 0.6);" data-parallax-speed="0.2"></div>

        <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                
                <div class="lg:col-span-6">
                    <span class="font-extrabold text-xs uppercase tracking-wider px-3.5 py-1.5 rounded-full border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">Hubungi Kami</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight mt-3 mb-4 txt-hitam">Mari Terhubung dengan LPK Bhakti Kencana</h2>
                    <p class="text-sm leading-relaxed mb-8 font-medium txt-hitam">
                        Punya pertanyaan seputar penitipan anak, layanan home care lansia, atau jadwal pendaftaran pelatihan kerja? Silakan kunjungi kantor kami di Cianjur atau hubungi kontak resmi di bawah ini.
                    </p>
                    
                    <div class="space-y-4 text-sm txt-hitam">
                        <div class="flex items-start space-x-3.5">
                            <div class="w-10 h-10 rounded-xl border flex items-center justify-center flex-shrink-0 txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                            </div>
                            <div>
                                <span class="font-extrabold block txt-hitam">Alamat Kantor</span>
                                <span class="text-xs block mb-1 font-medium txt-hitam">Jl. Lkr. Selatan No.22, Bojong, Kec. Karangtengah, Kabupaten Cianjur, Jawa Barat 43281</span>
                                <a href="https://www.google.com/maps/place/POLITEKNIK+BHAKTI+KENCANA/@-6.803601,107.1783545,763m/data=!3m1!1e3!4m6!3m5!1s0x2e6853d3c1dd7ec5:0xbac1a89e3f5507c0!8m2!3d-6.8039632!4d107.1788266!16s%2Fg%2F11z3cddw78?entry=ttu&g_ep=EgoyMDI2MTEwNC4wIKXMDSoASAFQAw%3D%3D" target="_blank" class="text-xs font-extrabold hover:underline inline-flex items-center gap-1 txt-hitam">
                                    📍 Buka di Google Maps &rarr;
                                </a>
                            </div>
                        </div>

                        <div class="flex items-center space-x-3.5">
                            <div class="w-10 h-10 rounded-xl border flex items-center justify-center flex-shrink-0 txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
                            </div>
                            <div>
                                <span class="font-extrabold block txt-hitam">WhatsApp Admin</span>
                                <a href="https://wa.me/6285793787231" target="_blank" class="text-xs font-extrabold hover:underline txt-hitam">085793787231</a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sisi Kanan: Google Maps Card -->
                <div class="lg:col-span-6">
                    <div class="p-2 rounded-2xl border overflow-hidden" style="background-color: var(--p-white); border-color: var(--p-white);">
                        <a href="https://www.google.com/maps/place/POLITEKNIK+BHAKTI+KENCANA/@-6.803601,107.1783545,763m/data=!3m1!1e3!4m6!3m5!1s0x2e6853d3c1dd7ec5:0xbac1a89e3f5507c0!8m2!3d-6.8039632!4d107.1788266!16s%2Fg%2F11z3cddw78?entry=ttu&g_ep=EgoyMDI2MTEwNC4wIKXMDSoASAFQAw%3D%3D" target="_blank" class="block w-full h-[350px] sm:h-[400px] rounded-xl overflow-hidden relative group cursor-pointer">
                            <iframe 
                                src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3960.835408990714!2d107.1788266!3d-6.8039632!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x2e6853d3c1dd7ec5:0xbac1a89e3f5507c0!2sPOLITEKNIK+BHAKTI+KENCANA!5e0!3m2!1sid!2sid!4v1600000000000!5m2!1sid!2sid" 
                                width="100%" height="100%" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                                class="w-full h-full transition duration-500 pointer-events-none" style="filter: grayscale(100%) contrast(105%);">
                            </iframe>

                            <div class="absolute inset-0 transition flex items-end justify-center pb-4" style="background-color: rgba(243, 244, 246, 0.25);">
                                <span class="text-xs px-4 py-2.5 rounded-xl transition inline-flex items-center gap-1.5 btn-booking">
                                    📍 Klik untuk Buka di Google Maps
                                </span>
                            </div>
                        </a>
                    </div>
                </div>

            </div>
        </div>
    </section>

    <!-- ================= WIDGET ASISTEN AI ================= -->
    <div class="fixed bottom-4 right-4 sm:bottom-6 sm:right-6 z-50 flex items-center space-x-3">
        <div class="px-4 py-2 rounded-2xl border text-xs font-extrabold hidden sm:block animate-bounce txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
            💬 Tanya Asisten AI 24 Jam
        </div>

        <button id="ai-chat-btn" class="w-14 h-14 sm:w-16 sm:h-16 rounded-full flex items-center justify-center transition hover:scale-110 overflow-hidden border-2 focus:outline-none relative flex-shrink-0 cursor-pointer" style="background-color: var(--p-white); border-color: var(--p-black);" aria-label="Buka Chat AI">
            <img src="assets/img/ai.png" alt="Asisten AI" class="w-full h-full object-cover">
        </button>

        <div id="ai-chat-popup" class="hidden absolute bottom-20 right-0 w-[92vw] sm:w-[440px] max-w-[480px] rounded-2xl border overflow-hidden flex flex-col h-[75vh] sm:h-[580px] transition-all" style="background-color: var(--p-white); border-color: var(--p-black);">
            <div class="p-4 flex items-center justify-between flex-shrink-0 border-b txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-black);">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-full overflow-hidden border flex-shrink-0" style="background-color: var(--p-white); border-color: var(--p-black);">
                        <img src="assets/img/ai.png" alt="AI" class="w-full h-full object-cover">
                    </div>
                    <div>
                        <h4 class="font-extrabold text-sm txt-hitam">Cika Asisten Ai</h4>
                        <span class="text-xs font-bold flex items-center gap-1 txt-hitam">● Online Siap Membantu</span>
                    </div>
                </div>
                <button id="ai-close-btn" class="hover:opacity-75 p-1 rounded-lg transition cursor-pointer txt-hitam">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>

            <div id="chat-messages" class="flex-1 p-4 overflow-y-auto space-y-4 text-sm" style="background-color: var(--p-white);">
                <div class="flex items-start space-x-2">
                    <div class="p-3.5 rounded-2xl rounded-tl-none max-w-[90%] leading-relaxed text-xs sm:text-sm font-medium border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                        Halo! Selamat datang di LPK Bhakti Kencana Cianjur. Ada yang bisa saya bantu? Ketik nama pekerja atau tanyakan jadwal yang tersedia 😊
                    </div>
                </div>
            </div>

            <div class="p-3 border-t flex items-center space-x-2 flex-shrink-0" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                <input type="text" id="chat-input" placeholder="Ketik nama pekerja / tanyakan jadwal..." class="flex-1 px-4 py-2.5 border rounded-xl text-sm focus:outline-none font-medium txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                <button id="chat-send" class="px-4 py-2.5 rounded-xl text-sm transition flex-shrink-0 cursor-pointer btn-booking">Kirim</button>
            </div>
        </div>
    </div>

    <!-- Skrip Chat AI -->
    <script>
        const aiChatBtn = document.getElementById('ai-chat-btn');
        const aiChatPopup = document.getElementById('ai-chat-popup');
        const aiCloseBtn = document.getElementById('ai-close-btn');
        const chatInput = document.getElementById('chat-input');
        const chatSend = document.getElementById('chat-send');
        const chatMessages = document.getElementById('chat-messages');

        const ADMIN_WHATSAPP_NUMBER = "6285199274269"; 
        let chatHistory = JSON.parse(localStorage.getItem('cika_chat_history')) || [];

        function loadSavedMessages() {
            chatHistory.forEach(chat => {
                const isUser = chat.role === 'user';
                const bubble = document.createElement('div');
                bubble.className = isUser ? 'flex justify-end' : 'flex items-start space-x-2';
                bubble.innerHTML = isUser 
                    ? `<div class="p-3 rounded-2xl rounded-tr-none max-w-[85%] leading-relaxed text-xs sm:text-sm font-semibold border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">${chat.message}</div>`
                    : `<div class="p-3.5 rounded-2xl rounded-tl-none max-w-[95%] leading-relaxed text-xs sm:text-sm font-medium border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">${chat.message}</div>`;
                chatMessages.appendChild(bubble);
            });
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }

        loadSavedMessages();

        aiChatBtn.addEventListener('click', () => {
            aiChatPopup.classList.toggle('hidden');
            if (!aiChatPopup.classList.contains('hidden')) chatInput.focus();
        });

        aiCloseBtn.addEventListener('click', () => { aiChatPopup.classList.add('hidden'); });

        function renderScheduleTable(pekerjaArray, filterType) {
            if (!pekerjaArray || pekerjaArray.length === 0) {
                return `<div class="mt-2 p-3 text-xs rounded-xl border font-bold txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">⚠️ Maaf, data pekerja tidak ditemukan.</div>`;
            }

            let titleBadge = "📋 Daftar Pekerja & Jadwal";
            if (filterType === 'tersedia') titleBadge = "✨ Pekerja yang SEDANG TERSEDIA";
            if (filterType === 'bertugas') titleBadge = "📌 Pekerja yang SEDANG BERTUGAS";

            let tableHtml = `
                <div class="mt-3 border rounded-xl overflow-hidden text-xs txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">
                    <div class="px-3.5 py-2.5 font-extrabold flex justify-between items-center txt-hitam" style="background-color: var(--p-light-gray);">
                        <span>${titleBadge}</span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">${pekerjaArray.length} Orang</span>
                    </div>
                    <div class="overflow-x-auto max-h-60">
                        <table class="w-full text-left border-collapse whitespace-nowrap">
                            <thead class="sticky top-0 border-b z-10 txt-hitam" style="background-color: var(--p-white); border-color: var(--p-light-gray);">
                                <tr>
                                    <th class="p-3 font-extrabold">Nama</th>
                                    <th class="p-3 font-extrabold">Spesialisasi</th>
                                    <th class="p-3 font-extrabold">Status</th>
                                    <th class="p-3 font-extrabold text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y" style="border-color: var(--p-light-gray);">
            `;

            pekerjaArray.forEach(p => {
                const isAvailable = p.status_pekerja.toLowerCase().includes('tersedia');
                const badgeBg = isAvailable ? 'var(--p-black)' : 'var(--p-light-gray)';
                const badgeColor = isAvailable ? 'var(--p-white)' : 'var(--p-black)';
                const textMessage = `Halo Admin LPK Bhakti Kencana, saya ingin booking pekerja atas nama *${p.nama_lengkap}* (${p.spesialisasi}).`;
                const waLink = `https://wa.me/${ADMIN_WHATSAPP_NUMBER}?text=${encodeURIComponent(textMessage)}`;

                tableHtml += `
                    <tr class="transition">
                        <td class="p-3 font-extrabold txt-hitam">${p.nama_lengkap}</td>
                        <td class="p-3 font-semibold txt-hitam">${p.spesialisasi}</td>
                        <td class="p-3"><span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold border" style="background-color: ${badgeBg}; color: ${badgeColor}; border-color: var(--p-black);">${p.status_pekerja}</span></td>
                        <td class="p-3 text-center">
                            <a href="${waLink}" target="_blank" class="px-3 py-1.5 rounded-lg text-[11px] inline-flex items-center gap-1 transition btn-booking">💬 Booking WA</a>
                        </td>
                    </tr>
                `;
            });

            tableHtml += `</tbody></table></div></div>`;
            return tableHtml;
        }

        async function handleSendMessage() {
            const userText = chatInput.value.trim();
            if (!userText) return;

            const userBubble = document.createElement('div');
            userBubble.className = 'flex justify-end';
            userBubble.innerHTML = `<div class="p-3 rounded-2xl rounded-tr-none max-w-[85%] leading-relaxed text-xs sm:text-sm font-semibold border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">${userText}</div>`;
            chatMessages.appendChild(userBubble);
            
            chatInput.value = '';
            chatMessages.scrollTop = chatMessages.scrollHeight;

            chatHistory.push({ role: 'user', message: userText });
            localStorage.setItem('cika_chat_history', JSON.stringify(chatHistory));

            const loadingBubble = document.createElement('div');
            loadingBubble.id = 'loading-ai';
            loadingBubble.className = 'flex items-start space-x-2';
            loadingBubble.innerHTML = `<div class="p-3 rounded-2xl rounded-tl-none max-w-[85%] text-xs italic font-semibold animate-pulse border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">Cika sedang menyiapkan informasi...</div>`;
            chatMessages.appendChild(loadingBubble);
            chatMessages.scrollTop = chatMessages.scrollHeight;

            try {
                const response = await fetch('admin/gemini-ai.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ message: userText, history: chatHistory })
                });

                const data = await response.json();
                const loadingElem = document.getElementById('loading-ai');
                if (loadingElem) loadingElem.remove();

                const aiBubble = document.createElement('div');
                aiBubble.className = 'flex items-start space-x-2';
                
                let contentHtml = `<div class="p-3.5 rounded-2xl rounded-tl-none max-w-[95%] leading-relaxed text-xs sm:text-sm font-medium border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">${data.reply}</div>`;
                if (data.show_table && data.pekerja_data) {
                    contentHtml = `
                        <div class="p-3.5 rounded-2xl rounded-tl-none max-w-[98%] leading-relaxed text-xs sm:text-sm font-medium border txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
                            <div class="mb-2">${data.reply}</div>
                            ${renderScheduleTable(data.pekerja_data, data.filter_type)}
                        </div>
                    `;
                }

                aiBubble.innerHTML = contentHtml;
                chatMessages.appendChild(aiBubble);
                chatMessages.scrollTop = chatMessages.scrollHeight;

                chatHistory.push({ role: 'assistant', message: data.reply });
                localStorage.setItem('cika_chat_history', JSON.stringify(chatHistory));

            } catch (error) {
                const loadingElem = document.getElementById('loading-ai');
                if (loadingElem) loadingElem.remove();
                
                const errBubble = document.createElement('div');
                errBubble.className = 'flex items-start space-x-2';
                errBubble.innerHTML = `<div class="p-3 rounded-2xl rounded-tr-none max-w-[85%] text-xs font-extrabold border txt-hitam" style="background-color: var(--p-white); border-color: var(--p-black);">Maaf, terjadi kendala koneksi. Silakan coba lagi.</div>`;
                chatMessages.appendChild(errBubble);
                chatMessages.scrollTop = chatMessages.scrollHeight;
            }
        }

        chatSend.addEventListener('click', handleSendMessage);
        chatInput.addEventListener('keypress', (e) => { if (e.key === 'Enter') handleSendMessage(); });
    </script>

    <!-- ================= ENGINE SCROLLPINNING, PARALLAX & HORIZONTAL SCROLL ================= -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const progressBar = document.getElementById("scroll-progress-bar");
            const parallaxEls = document.querySelectorAll(".parallax-bg");
            const layananStage = document.getElementById("layanan-scroll-stage");
            const layananTrack = document.getElementById("layanan-horizontal-track");
            const layananContainer = document.getElementById("layanan-container");
            const layananHProgress = document.getElementById("layanan-h-progress");

            let ticking = false;

            function updateScrollEffects() {
                const scrollY = window.scrollY || window.pageYOffset;
                const docHeight = document.documentElement.scrollHeight - window.innerHeight;

                if (progressBar) {
                    const globalPct = docHeight > 0 ? Math.min(100, Math.max(0, (scrollY / docHeight) * 100)) : 0;
                    progressBar.style.width = globalPct + "%";
                }

                parallaxEls.forEach(el => {
                    const parent = el.parentElement;
                    if (!parent) return;
                    const rect = parent.getBoundingClientRect();
                    const speed = parseFloat(el.getAttribute("data-parallax-speed")) || 0.2;
                    const centerOffset = rect.top + rect.height / 2 - window.innerHeight / 2;
                    const yOffset = -centerOffset * speed;
                    el.style.setProperty("--parallax-y", yOffset.toFixed(1) + "px");
                });

                if (layananStage && layananTrack && layananContainer && window.innerWidth >= 1024) {
                    const stageRect = layananStage.getBoundingClientRect();
                    const scrollableDistance = layananStage.offsetHeight - window.innerHeight;

                    if (scrollableDistance > 0) {
                        const rawProgress = -stageRect.top / scrollableDistance;
                        const clampedProgress = Math.min(1, Math.max(0, rawProgress));
                        const maxHorizontalMove = Math.max(0, layananTrack.scrollWidth - layananContainer.clientWidth);

                        layananTrack.style.transform = `translate3d(-${(clampedProgress * maxHorizontalMove).toFixed(1)}px, 0, 0)`;

                        if (layananHProgress) {
                            layananHProgress.style.width = (clampedProgress * 100).toFixed(1) + "%";
                        }
                    }
                } else if (layananTrack) {
                    layananTrack.style.transform = "translate3d(0, 0, 0)";
                }

                ticking = false;
            }

            window.addEventListener("scroll", function() {
                if (!ticking) {
                    window.requestAnimationFrame(updateScrollEffects);
                    ticking = true;
                }
            }, { passive: true });

            window.addEventListener("resize", updateScrollEffects);
            updateScrollEffects();
        });
    </script>

    <!-- Inisialisasi AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            once: false,      
            mirror: true,     
            duration: 900,    
            offset: 50,       
        });
    </script>

    <!-- ================= FOOTER ================= -->
    <footer class="py-12 text-center text-sm border-t font-bold txt-hitam" style="background-color: var(--p-light-gray); border-color: var(--p-light-gray);">
        <p>&copy; 2026/2027 LPK Politeknik Bhakti Kencana. All rights reserved.</p>
    </footer>

</body>
</html>