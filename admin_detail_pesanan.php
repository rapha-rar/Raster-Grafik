<?php
session_start();
require_once 'config/database.php';
require_once 'batalkan_kedaluwarsa.php';
batalkanPesananKedaluwarsa($koneksi);

if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$id_admin = intval($_SESSION['id_user']);
$id_pesanan = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id_pesanan <= 0) {
    header("Location: admin_pesanan.php");
    exit();
}

function uraiCatatanAdmin($teks)
{
    $spek = [];
    $catatan = [];
    $alamat = '';
    foreach (preg_split('/\R/', (string) $teks) as $baris) {
        $baris = trim($baris);
        if ($baris === '') { continue; }
        if (strpos($baris, 'Spesifikasi: ') === 0) {
            foreach (explode('; ', substr($baris, 13)) as $pasang) {
                $p = explode(': ', $pasang, 2);
                if (count($p) === 2) { $spek[$p[0]] = $p[1]; }
            }
        } elseif (strpos($baris, 'Alamat pengiriman: ') === 0) {
            $alamat = substr($baris, 19);
        } elseif (strpos($baris, 'Catatan: ') === 0) {
            $catatan[] = substr($baris, 9);
        } else {
            $catatan[] = $baris;
        }
    }
    return [$spek, $catatan, $alamat];
}

function uraiFileDesain($nilai)
{
    $mentah = trim((string) $nilai);
    if ($mentah === '') { return []; }
    $json = json_decode($mentah, true);
    if (is_array($json)) {
        return array_values(array_filter(array_map('trim', $json)));
    }
    return array_values(array_filter(array_map('trim', explode(',', $mentah))));
}

function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

// Proses update status dari halaman detail admin
if (isset($_POST['update_status'])) {
    $status_pembayaran = mysqli_real_escape_string($koneksi, $_POST['status_pembayaran']);
    $status_pesanan = mysqli_real_escape_string($koneksi, $_POST['status_pesanan']);
    $keterangan = trim($_POST['keterangan'] ?? '');

    $q_update = "UPDATE pesanan SET status_pembayaran = '$status_pembayaran', status_pesanan = '$status_pesanan' WHERE id_pesanan = $id_pesanan";
    if (mysqli_query($koneksi, $q_update)) {
        if ($keterangan === '') {
            $keterangan = "Admin memperbarui status menjadi " . ucfirst(str_replace('_', ' ', $status_pesanan)) . " (Pembayaran: " . ucfirst(str_replace('_', ' ', $status_pembayaran)) . ").";
        }
        $ket_sql = mysqli_real_escape_string($koneksi, $keterangan);
        $st_label = mysqli_real_escape_string($koneksi, ucfirst(str_replace('_', ' ', $status_pesanan)));
        mysqli_query($koneksi, "INSERT INTO riwayat_status (id_pesanan, status, keterangan, diupdate_oleh) VALUES ($id_pesanan, '$st_label', '$ket_sql', $id_admin)");
        echo "<script>alert('Status pesanan berhasil diperbarui!'); window.location='admin_detail_pesanan.php?id=$id_pesanan';</script>";
        exit();
    } else {
        echo "<script>alert('Gagal memperbarui status!'); window.history.back();</script>";
        exit();
    }
}

$query_pesanan = "SELECT p.*, u.nama AS nama_pelanggan, u.no_whatsapp, u.email AS email_pelanggan, u.alamat_lengkap AS alamat_profil,
                         d.*, pr.nama_produk, pr.tipe_harga, pr.gambar_katalog
                  FROM pesanan p
                  JOIN users u ON p.id_user = u.id_user
                  JOIN detail_pesanan d ON p.id_pesanan = d.id_pesanan
                  JOIN produk pr ON d.id_produk = pr.id_produk
                  WHERE p.id_pesanan = $id_pesanan";
$result = mysqli_query($koneksi, $query_pesanan);
if (!$result || mysqli_num_rows($result) == 0) {
    header("Location: admin_pesanan.php");
    exit();
}

$daftar_item = [];
while ($baris = mysqli_fetch_assoc($result)) {
    $daftar_item[] = $baris;
}
$pesanan = $daftar_item[0];

$total_subtotal = 0;
$total_biaya_desain = 0;
$alamat_teks = trim((string) ($pesanan['alamat_pengiriman'] ?? ($pesanan['alamat'] ?? '')));
foreach ($daftar_item as $indeks => $baris) {
    $total_subtotal += (float) $baris['subtotal'];
    $total_biaya_desain += (float) $baris['biaya_desain_custom'];
    list($spek, $catatan_bebas, $alamat_baris) = uraiCatatanAdmin($baris['catatan_desain'] ?? '');
    $daftar_item[$indeks]['_spek'] = $spek;
    $daftar_item[$indeks]['_catatan'] = $catatan_bebas;
    $daftar_item[$indeks]['_files'] = uraiFileDesain($baris['file_desain'] ?? '');
    if ($alamat_teks === '' && $alamat_baris !== '') {
        $alamat_teks = $alamat_baris;
    }
}

$query_riwayat = mysqli_query($koneksi, "SELECT * FROM riwayat_status WHERE id_pesanan = $id_pesanan ORDER BY waktu_update DESC");
$metode_pembayaran = !empty($pesanan['metode_pembayaran']) ? strtoupper($pesanan['metode_pembayaran']) : '-';
$label_pengiriman = ($pesanan['metode_pengiriman'] == 'kirim_ojol') ? 'Kirim via Ojek Online (COD Ongkir)' : (($pesanan['metode_pengiriman'] == 'ambil_sendiri') ? 'Ambil Sendiri di Toko' : str_replace('_', ' ', $pesanan['metode_pengiriman']));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan <?= htmlspecialchars($pesanan['nomor_invoice']); ?> - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { background: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; color: #0f172a; }
        .navbar-admin { background: #0f172a; padding: 15px 0; }
        .logo-raster { color: #2373F4; font-weight: 900; letter-spacing: -0.5px; }
        .logo-grafik { color: #ffffff; font-weight: 900; letter-spacing: -0.5px; }
        .nav-link-admin { color: #94a3b8; font-weight: 600; padding: 8px 16px; border-radius: 8px; transition: 0.3s; text-decoration: none; }
        .nav-link-admin:hover, .nav-link-admin.active { color: #ffffff; background: rgba(255,255,255,0.1); }
        .card-admin { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.03); }
        .badge-soft { padding: 6px 12px; border-radius: 50px; font-weight: 700; font-size: 0.75rem; letter-spacing: 0.4px; }
        .item-box { border: 1px solid #e2e8f0; border-radius: 12px; padding: 1rem; background: #ffffff; }
        .item-box + .item-box { margin-top: 1rem; }
        .item-thumb { width: 68px; height: 68px; object-fit: cover; border-radius: 10px; border: 1px solid #e2e8f0; background: #f1f5f9; flex-shrink: 0; }
        .spek-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 0.75rem 1rem; margin-top: 0.85rem; padding-top: 0.85rem; border-top: 1px dashed #e2e8f0; }
        .spek-label { font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #64748b; letter-spacing: 0.4px; display: block; }
        .spek-val { font-size: 0.9rem; font-weight: 600; color: #0f172a; }
        .bukti-img { max-height: 280px; width: 100%; object-fit: contain; border-radius: 10px; border: 1px solid #e2e8f0; background: #f8fafc; }
        .timeline-item { position: relative; padding-left: 1.4rem; padding-bottom: 1rem; border-left: 2px solid #e2e8f0; }
        .timeline-item:last-child { border-left-color: transparent; padding-bottom: 0; }
        .timeline-item::before { content: ""; position: absolute; left: -6px; top: 4px; width: 10px; height: 10px; border-radius: 50%; background: #2373F4; }
    </style>
</head>
<body>
    <nav class="navbar-admin mb-4">
        <div class="container-fluid px-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <a href="admin_pesanan.php" class="text-decoration-none fs-4 me-2">
                    <span class="logo-raster">RASTER</span><span class="logo-grafik">GRAFIK</span>
                    <span class="text-secondary fs-6 fw-normal ms-2 border-start border-secondary ps-2">Admin Panel</span>
                </a>
                <a href="admin_pesanan.php" class="nav-link-admin active"><i class="bi bi-cart-check me-2"></i>Kelola Pesanan</a>
                <a href="admin_rekap.php" class="nav-link-admin"><i class="bi bi-bar-chart-line me-2"></i>Rekapitulasi</a>
                <a href="admin_kategori.php" class="nav-link-admin"><i class="bi bi-tags me-2"></i>Kelola Kategori</a>
                <a href="admin_produk.php" class="nav-link-admin"><i class="bi bi-box-seam me-2"></i>Kelola Produk</a>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="text-light fw-medium"><i class="bi bi-person-circle me-2 text-primary"></i> <?= htmlspecialchars($_SESSION['nama'] ?? 'Admin'); ?></span>
                <a href="logout.php" class="btn btn-outline-danger btn-sm fw-bold px-3 border-danger border-opacity-50">Keluar</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4 pb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <a href="admin_pesanan.php" class="btn btn-light border rounded-pill px-3 fw-bold shadow-sm">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <div>
                    <h3 class="fw-bold m-0"><?= htmlspecialchars($pesanan['nomor_invoice']); ?></h3>
                    <small class="text-muted fw-medium"><i class="bi bi-clock me-1"></i>Dipesan pada <?= date('d M Y, H:i', strtotime($pesanan['waktu_pesan'])); ?></small>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($pesanan['status_pembayaran'] == 'belum_bayar'): ?>
                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 badge-soft">Belum Bayar</span>
                <?php elseif ($pesanan['status_pembayaran'] == 'menunggu_verifikasi'): ?>
                    <span class="badge bg-warning bg-opacity-25 text-dark border border-warning badge-soft"><i class="bi bi-hourglass-split me-1"></i>Menunggu Verifikasi</span>
                <?php elseif ($pesanan['status_pembayaran'] == 'kedaluwarsa'): ?>
                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 badge-soft">Kedaluwarsa</span>
                <?php else: ?>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 badge-soft"><i class="bi bi-check-circle me-1"></i>Lunas</span>
                <?php endif; ?>

                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 badge-soft text-capitalize">
                    Status: <?= htmlspecialchars(str_replace('_', ' ', $pesanan['status_pesanan'])); ?>
                </span>
            </div>
        </div>

        <div class="row g-4">
            <!-- Kolom Kiri: Item & File Desain + Riwayat -->
            <div class="col-lg-8">
                <div class="card-admin p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold m-0"><i class="bi bi-box-seam text-primary me-2"></i>Rincian Item Pesanan</h5>
                        <span class="badge bg-light text-dark border fw-bold"><?= count($daftar_item); ?> item</span>
                    </div>

                    <?php foreach ($daftar_item as $indeks => $item):
                        $mentah = (string) ($item['gambar_katalog'] ?? '');
                        $dec = json_decode($mentah, true);
                        $thumb = is_array($dec) ? ($dec[0] ?? '') : $mentah;
                        $img_src = (strpos(trim($thumb), 'http') === 0) ? trim($thumb) : 'public/uploads/produk/' . trim($thumb);
                        $meteran = ($item['tipe_harga'] == 'meteran');
                        $subtotal_item = (float) $item['subtotal'] + (float) $item['biaya_desain_custom'];
                    ?>
                        <div class="item-box">
                            <div class="d-flex justify-content-between align-items-start gap-3">
                                <div class="d-flex align-items-center gap-3">
                                    <img src="<?= htmlspecialchars($img_src); ?>" class="item-thumb" alt="<?= htmlspecialchars($item['nama_produk']); ?>" onerror="this.onerror=null;this.src='https://via.placeholder.com/100/f1f5f9/0f172a?text=No+Img'">
                                    <div>
                                        <?php if (count($daftar_item) > 1): ?>
                                            <span class="text-muted small fw-bold d-block">Item <?= $indeks + 1; ?></span>
                                        <?php endif; ?>
                                        <h6 class="fw-bold mb-1"><?= htmlspecialchars($item['nama_produk']); ?></h6>
                                        <span class="badge bg-light text-secondary border"><?= $meteran ? 'Produk Meteran' : 'Produk Satuan'; ?></span>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold text-primary fs-6"><?= rupiah($subtotal_item); ?></div>
                                    <?php if ((float) $item['biaya_desain_custom'] > 0): ?>
                                        <small class="text-muted d-block">+ Custom desain <?= rupiah($item['biaya_desain_custom']); ?></small>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="spek-grid">
                                <div>
                                    <span class="spek-label">Ukuran</span>
                                    <span class="spek-val"><?= $meteran ? htmlspecialchars($item['panjang']) . ' m &times; ' . htmlspecialchars($item['lebar']) . ' m' : 'Satuan (pcs)'; ?></span>
                                </div>
                                <div>
                                    <span class="spek-label">Jumlah Cetak</span>
                                    <span class="spek-val"><?= intval($item['jumlah'] ?? ($item['qty'] ?? 1)); ?></span>
                                </div>
                                <div>
                                    <span class="spek-label">Opsi Desain</span>
                                    <span class="spek-val"><?= ($item['opsi_desain'] == 'custom_desain') ? 'Request Custom (+50rb)' : 'Desain Mandiri'; ?></span>
                                </div>
                                <?php foreach ($item['_spek'] as $kategori => $nilai): ?>
                                    <div>
                                        <span class="spek-label"><?= htmlspecialchars($kategori); ?></span>
                                        <span class="spek-val"><?= htmlspecialchars($nilai); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-3 pt-3 border-top">
                                <span class="spek-label mb-2">File Desain Pelanggan</span>
                                <?php if (!empty($item['_files'])): ?>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ($item['_files'] as $idx_f => $nama_file): ?>
                                            <a href="public/uploads/file_desain/<?= rawurlencode($nama_file); ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-pill fw-semibold">
                                                <i class="bi bi-file-earmark-arrow-down me-1"></i><?= htmlspecialchars($nama_file); ?>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small fw-medium">Tidak ada file desain terlampir.</span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($item['_catatan'])): ?>
                                <div class="mt-3 p-3 rounded-3 bg-light border">
                                    <span class="spek-label mb-1">Catatan / Instruksi Pelanggan</span>
                                    <div class="small fw-medium text-dark"><?= nl2br(htmlspecialchars(implode("\n", $item['_catatan']))); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="mt-4 pt-3 border-top">
                        <div class="d-flex justify-content-between mb-2 small fw-medium text-muted">
                            <span>Subtotal Produk</span>
                            <span class="text-dark fw-bold"><?= rupiah($total_subtotal); ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2 small fw-medium text-muted">
                            <span>Total Biaya Desain Custom</span>
                            <span class="text-dark fw-bold"><?= rupiah($total_biaya_desain); ?></span>
                        </div>
                        <div class="d-flex justify-content-between pt-2 border-top align-items-center">
                            <span class="fw-bold fs-6">Total Tagihan</span>
                            <span class="fw-bold fs-4 text-primary"><?= rupiah($pesanan['total_tagihan']); ?></span>
                        </div>
                    </div>
                </div>

                <div class="card-admin p-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Status Pesanan</h5>
                    <?php if ($query_riwayat && mysqli_num_rows($query_riwayat) > 0): ?>
                        <div>
                            <?php while ($riwayat = mysqli_fetch_assoc($query_riwayat)): ?>
                                <div class="timeline-item">
                                    <div class="small text-muted fw-semibold"><?= date('d M Y, H:i', strtotime($riwayat['waktu_update'])); ?></div>
                                    <div class="fw-bold text-dark text-capitalize"><?= htmlspecialchars(str_replace('_', ' ', $riwayat['status'])); ?></div>
                                    <div class="small text-secondary"><?= htmlspecialchars($riwayat['keterangan']); ?></div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small m-0">Belum ada riwayat status tercatat.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Kolom Kanan: Info Pelanggan, Bukti Transfer & Update Status -->
            <div class="col-lg-4">
                <div class="card-admin p-4 mb-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-person-badge text-primary me-2"></i>Informasi Pelanggan</h5>
                    <div class="mb-3">
                        <span class="spek-label">Nama Lengkap</span>
                        <span class="spek-val"><?= htmlspecialchars($pesanan['nama_pelanggan']); ?></span>
                    </div>
                    <div class="mb-3">
                        <span class="spek-label">No. WhatsApp</span>
                        <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $pesanan['no_whatsapp']); ?>" target="_blank" class="btn btn-sm btn-success rounded-pill fw-bold mt-1">
                            <i class="bi bi-whatsapp me-1"></i><?= htmlspecialchars($pesanan['no_whatsapp']); ?>
                        </a>
                    </div>
                    <?php if (!empty($pesanan['email_pelanggan'])): ?>
                    <div class="mb-3">
                        <span class="spek-label">Email</span>
                        <span class="spek-val"><?= htmlspecialchars($pesanan['email_pelanggan']); ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="pt-3 border-top">
                        <span class="spek-label">Metode Pengiriman</span>
                        <span class="spek-val d-block mb-2"><i class="bi bi-truck me-1 text-primary"></i><?= htmlspecialchars($label_pengiriman); ?></span>
                        <?php if ($alamat_teks !== ''): ?>
                            <span class="spek-label">Alamat Pengiriman</span>
                            <div class="small fw-medium text-dark bg-light p-2 rounded border mt-1"><?= nl2br(htmlspecialchars($alamat_teks)); ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-admin p-4 mb-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-credit-card text-primary me-2"></i>Pembayaran & Bukti</h5>
                    <div class="mb-3">
                        <span class="spek-label">Metode Pembayaran</span>
                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2 fw-bold mt-1">
                            <?= htmlspecialchars($metode_pembayaran); ?>
                        </span>
                    </div>
                    <div>
                        <span class="spek-label mb-2">Bukti Transfer Pelanggan</span>
                        <?php if (!empty($pesanan['bukti_bayar'])):
                            $bukti_path = 'public/uploads/bukti_transfer/' . $pesanan['bukti_bayar'];
                            $ext_bukti = strtolower(pathinfo($pesanan['bukti_bayar'], PATHINFO_EXTENSION));
                        ?>
                            <?php if ($ext_bukti === 'pdf'): ?>
                                <a href="<?= htmlspecialchars($bukti_path); ?>" target="_blank" class="btn btn-outline-primary w-100 rounded-pill fw-bold">
                                    <i class="bi bi-file-earmark-pdf me-1"></i> Lihat Bukti PDF
                                </a>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars($bukti_path); ?>" target="_blank" title="Klik untuk memperbesar">
                                    <img src="<?= htmlspecialchars($bukti_path); ?>" alt="Bukti Transfer" class="bukti-img mb-2">
                                </a>
                                <a href="<?= htmlspecialchars($bukti_path); ?>" target="_blank" class="btn btn-sm btn-light border w-100 rounded-pill fw-semibold">
                                    <i class="bi bi-arrows-fullscreen me-1"></i>Buka Gambar Penuh
                                </a>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="p-3 bg-light rounded-3 border text-center text-muted small fw-medium">
                                <i class="bi bi-image fs-4 d-block mb-1"></i>
                                Pelanggan belum mengunggah bukti pembayaran.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-admin p-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-pencil-square text-primary me-2"></i>Update Status Pesanan</h5>
                    <form action="" method="POST">
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Status Pembayaran</label>
                            <select name="status_pembayaran" class="form-select fw-medium" required>
                                <option value="belum_bayar" <?= ($pesanan['status_pembayaran'] == 'belum_bayar') ? 'selected' : ''; ?>>Belum Bayar</option>
                                <option value="menunggu_verifikasi" <?= ($pesanan['status_pembayaran'] == 'menunggu_verifikasi') ? 'selected' : ''; ?>>Menunggu Verifikasi</option>
                                <option value="lunas" <?= ($pesanan['status_pembayaran'] == 'lunas') ? 'selected' : ''; ?>>Lunas</option>
                                <option value="kedaluwarsa" <?= ($pesanan['status_pembayaran'] == 'kedaluwarsa') ? 'selected' : ''; ?>>Kedaluwarsa</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Status Pesanan</label>
                            <select name="status_pesanan" class="form-select fw-medium" required>
                                <option value="pending" <?= ($pesanan['status_pesanan'] == 'pending') ? 'selected' : ''; ?>>Pending (Menunggu)</option>
                                <option value="diproses" <?= ($pesanan['status_pesanan'] == 'diproses') ? 'selected' : ''; ?>>Diproses (Sedang Dicetak)</option>
                                <option value="dikirim" <?= ($pesanan['status_pesanan'] == 'dikirim') ? 'selected' : ''; ?>>Dikirim (Dalam Perjalanan)</option>
                                <option value="selesai" <?= ($pesanan['status_pesanan'] == 'selesai') ? 'selected' : ''; ?>>Selesai (Pesanan Diterima)</option>
                                <option value="dibatalkan" <?= ($pesanan['status_pesanan'] == 'dibatalkan') ? 'selected' : ''; ?>>Dibatalkan</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Catatan Riwayat (Opsional)</label>
                            <textarea name="keterangan" class="form-control" rows="2" placeholder="Contoh: Pembayaran terverifikasi, masuk antrian cetak"></textarea>
                        </div>
                        <button type="submit" name="update_status" class="btn btn-primary w-100 rounded-pill fw-bold py-2">
                            <i class="bi bi-save me-1"></i> Simpan Perubahan
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
