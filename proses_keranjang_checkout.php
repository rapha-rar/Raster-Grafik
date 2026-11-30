<?php
session_start();
require_once 'config/database.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function keluar($pesan, $tujuan = null)
{
    $js = json_encode($pesan, JSON_UNESCAPED_UNICODE);
    if ($tujuan) {
        echo "<script>alert($js); window.location=" . json_encode($tujuan) . ";</script>";
    } else {
        echo "<script>alert($js); window.history.back();</script>";
    }
    exit();
}

function kolomAda($koneksi, $tabel, $kolom)
{
    $tabel = preg_replace('/[^a-z_]/i', '', $tabel);
    $kolom = mysqli_real_escape_string($koneksi, $kolom);
    $hasil = mysqli_query($koneksi, "SHOW COLUMNS FROM `$tabel` LIKE '$kolom'");
    return $hasil && mysqli_num_rows($hasil) > 0;
}

function kolomTabel($koneksi, $tabel)
{
    $tabel = preg_replace('/[^a-z_]/i', '', $tabel);
    $hasil = mysqli_query($koneksi, "SHOW COLUMNS FROM `$tabel`");
    $daftar = [];
    while ($r = mysqli_fetch_assoc($hasil)) { $daftar[] = $r['Field']; }
    return $daftar;
}

function pilihKolom($ada, $kandidat)
{
    foreach ($kandidat as $k) {
        if (in_array($k, $ada, true)) { return $k; }
    }
    return null;
}

function ambilNilai($row, $kandidat, $bawaan)
{
    foreach ($kandidat as $k) {
        if (array_key_exists($k, $row) && $row[$k] !== null) { return $row[$k]; }
    }
    return $bawaan;
}

function sisipDinamis($koneksi, $tabel, $ada, $peta, $nilai, $wajib)
{
    $kolom = [];
    $tanda = [];
    $tipe = '';
    $param = [];
    foreach ($peta as $logis => $kandidat) {
        $k = pilihKolom($ada, $kandidat);
        if ($k === null) {
            if (in_array($logis, $wajib, true)) {
                throw new Exception("Tabel $tabel tidak punya kolom untuk '$logis'. Kolom yang ada: " . implode(', ', $ada));
            }
            continue;
        }
        $v = $nilai[$logis];
        $kolom[] = "`$k`";
        $tanda[] = '?';
        $tipe .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's');
        $param[] = $v;
    }
    $st = mysqli_prepare($koneksi, "INSERT INTO `$tabel` (" . implode(', ', $kolom) . ") VALUES (" . implode(', ', $tanda) . ")");
    mysqli_stmt_bind_param($st, $tipe, ...$param);
    mysqli_stmt_execute($st);
    $id = mysqli_insert_id($koneksi);
    mysqli_stmt_close($st);
    return $id;
}

function jadikanKolomTeks($koneksi, $tabel, $kolom)
{
    $tabel = preg_replace('/[^a-z_]/i', '', $tabel);
    $kolom = preg_replace('/[^a-z_]/i', '', $kolom);
    $hasil = mysqli_query($koneksi, "SHOW COLUMNS FROM `$tabel` LIKE '$kolom'");
    $baris = $hasil ? mysqli_fetch_assoc($hasil) : null;
    if ($baris && preg_match('/^(var)?char/i', $baris['Type'])) {
        mysqli_query($koneksi, "ALTER TABLE `$tabel` MODIFY `$kolom` TEXT NULL");
    }
}

function pastikanKolomKeranjang($koneksi)
{
    $ada = kolomTabel($koneksi, 'keranjang');
    $butuh = [
        'spesifikasi_pilihan' => 'TEXT NULL',
        'file_desain'         => 'TEXT NULL',
        'catatan'             => 'TEXT NULL',
        'total_harga'         => 'DECIMAL(15,2) NOT NULL DEFAULT 0',
    ];
    foreach ($butuh as $nama => $definisi) {
        if (!in_array($nama, $ada, true)) {
            mysqli_query($koneksi, "ALTER TABLE `keranjang` ADD COLUMN `$nama` $definisi");
        }
    }
    jadikanKolomTeks($koneksi, 'keranjang', 'file_desain');
    return kolomTabel($koneksi, 'keranjang');
}

function cariSpek($spek, $nama)
{
    foreach ($spek as $kunci => $nilai) {
        if (strcasecmp($kunci, $nama) === 0) { return (string) $nilai; }
    }
    return '';
}

function alamatProfil($koneksi, $id_user)
{
    $st = mysqli_prepare($koneksi, "SELECT alamat_lengkap FROM users WHERE id_user = ?");
    mysqli_stmt_bind_param($st, 'i', $id_user);
    mysqli_stmt_execute($st);
    $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return trim((string) ($baris['alamat_lengkap'] ?? ''));
}

function petaMetodeBayar($nilai)
{
    $n = strtolower((string) $nilai);
    if (strpos($n, 'bri') !== false) { return 'bri'; }
    if (strpos($n, 'mandiri') !== false) { return 'mandiri'; }
    if (strpos($n, 'bca') !== false || strpos($n, 'transfer') !== false) { return 'bca'; }
    return 'qris';
}

function daftarBerkas($berkas)
{
    if (!$berkas || !isset($berkas['name'])) { return []; }
    $hasil = [];
    if (is_array($berkas['name'])) {
        foreach ($berkas['name'] as $i => $nama) {
            $hasil[] = ['name' => $nama, 'tmp_name' => $berkas['tmp_name'][$i], 'error' => $berkas['error'][$i], 'size' => $berkas['size'][$i]];
        }
    } else {
        $hasil[] = $berkas;
    }
    return array_values(array_filter($hasil, function ($b) { return $b['error'] !== UPLOAD_ERR_NO_FILE; }));
}

function simpanFileDesain($berkas)
{
    $daftar = daftarBerkas($berkas);
    if (empty($daftar)) { return ''; }
    $diizinkan = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'ai', 'psd', 'cdr', 'eps', 'svg', 'zip', 'rar'];
    foreach ($daftar as $b) {
        if ($b['error'] !== UPLOAD_ERR_OK) { throw new Exception('Gagal mengunggah file desain.'); }
        if ($b['size'] > 10 * 1024 * 1024) { throw new Exception('Ukuran tiap file maksimal 10 MB.'); }
        if (!in_array(strtolower(pathinfo($b['name'], PATHINFO_EXTENSION)), $diizinkan, true)) { throw new Exception('Format file tidak didukung: ' . $b['name']); }
    }
    $dir = 'public/uploads/file_desain/';
    if (!is_dir($dir)) { mkdir($dir, 0777, true); }
    $tersimpan = [];
    foreach ($daftar as $i => $b) {
        $ext = strtolower(pathinfo($b['name'], PATHINFO_EXTENSION));
        $nama = 'DESAIN_' . time() . '_' . rand(100, 999) . ($i + 1) . '.' . $ext;
        if (!move_uploaded_file($b['tmp_name'], $dir . $nama)) {
            foreach ($tersimpan as $dihapus) { @unlink($dir . $dihapus); }
            throw new Exception('Gagal menyimpan file desain.');
        }
        $tersimpan[] = $nama;
    }
    return implode(',', $tersimpan);
}

function susunCatatan($spesifikasi, $catatan)
{
    $baris = [];
    foreach ($spesifikasi as $kategori => $nilai) {
        if ($kategori === 'Opsi desain' || $kategori === 'Instruksi desain') { continue; }
        $baris[] = $kategori . ': ' . $nilai;
    }
    $teks = '';
    if ($baris) { $teks .= 'Spesifikasi: ' . implode('; ', $baris); }
    if (!empty($spesifikasi['Instruksi desain'])) { $teks .= ($teks !== '' ? "\n" : '') . 'Instruksi desain: ' . $spesifikasi['Instruksi desain']; }
    if (trim((string) $catatan) !== '') { $teks .= ($teks !== '' ? "\n" : '') . 'Catatan: ' . trim($catatan); }
    return $teks;
}

function buatNomorInvoice($koneksi)
{
    for ($i = 0; $i < 30; $i++) {
        $nomor = 'INV-' . date('Ymd') . '-' . rand(100, 999);
        $cek = mysqli_query($koneksi, "SELECT 1 FROM pesanan WHERE nomor_invoice = '$nomor'");
        if (mysqli_num_rows($cek) === 0) { return $nomor; }
    }
    return 'INV-' . date('Ymd') . '-' . rand(1000, 9999);
}

function susunItem($koneksi, $id_produk, $panjang, $lebar, $qty, $spesifikasi_post, $opsi_desain_raw, $catatan, $file_desain, $instruksi = '')
{
    $stmt = mysqli_prepare($koneksi, "SELECT * FROM produk WHERE id_produk = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id_produk);
    mysqli_stmt_execute($stmt);
    $produk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$produk) { throw new Exception('Produk tidak ditemukan.'); }

    $meteran = ($produk['tipe_harga'] == 'meteran');
    if (!$meteran) { $panjang = 1; $lebar = 1; }
    if ($meteran && ($panjang <= 0 || $lebar <= 0)) { throw new Exception('Panjang dan lebar harus lebih dari 0.'); }
    if ($qty < 1) { throw new Exception('Jumlah cetak minimal 1.'); }

    $harga = (float) $produk['harga_dasar'];
    $subtotal = $meteran ? ($panjang * $lebar * $qty * $harga) : ($qty * $harga);
    $custom = in_array($opsi_desain_raw, ['custom_desain', 'custom'], true);

    $master = json_decode($produk['spesifikasi_json'] ?? '{}', true);
    if (!is_array($master)) { $master = []; }
    $pilihan = [];
    foreach ($master as $kategori => $daftar) {
        $dipilih = is_array($spesifikasi_post) ? ($spesifikasi_post[$kategori] ?? null) : null;
        if (is_string($dipilih) && is_array($daftar) && in_array($dipilih, $daftar, true)) {
            $pilihan[$kategori] = $dipilih;
        }
    }
    $pilihan['Opsi desain'] = $custom ? 'Request custom (+Rp 50.000)' : 'Desain mandiri';
    if ($custom && $instruksi !== '') {
        $pilihan['Instruksi desain'] = function_exists('mb_substr') ? mb_substr($instruksi, 0, 1000) : substr($instruksi, 0, 1000);
    }

    return [
        'id_produk'    => $id_produk,
        'panjang'      => (float) $panjang,
        'lebar'        => (float) $lebar,
        'jumlah'       => $qty,
        'subtotal'     => $subtotal,
        'biaya_desain' => $custom ? 50000 : 0,
        'opsi_desain'  => $custom ? 'custom_desain' : 'upload_mandiri',
        'file_desain'  => $file_desain,
        'catatan'      => $catatan,
        'spesifikasi'  => $pilihan,
    ];
}

function buatPesanan($koneksi, $id_user, $items, $pengiriman, $alamat, $metode)
{
    $total = 0;
    foreach ($items as $it) { $total += $it['subtotal'] + $it['biaya_desain']; }
    $nomor = buatNomorInvoice($koneksi);

    $kolom_alamat = null;
    foreach (['alamat_pengiriman', 'alamat'] as $k) {
        if (kolomAda($koneksi, 'pesanan', $k)) { $kolom_alamat = $k; break; }
    }

    mysqli_begin_transaction($koneksi);
    try {
        if ($kolom_alamat) {
            $st = mysqli_prepare($koneksi, "INSERT INTO pesanan (nomor_invoice, id_user, metode_pengiriman, metode_pembayaran, total_tagihan, `$kolom_alamat`) VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($st, 'sissds', $nomor, $id_user, $pengiriman, $metode, $total, $alamat);
        } else {
            $st = mysqli_prepare($koneksi, "INSERT INTO pesanan (nomor_invoice, id_user, metode_pengiriman, metode_pembayaran, total_tagihan) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($st, 'sissd', $nomor, $id_user, $pengiriman, $metode, $total);
        }
        mysqli_stmt_execute($st);
        $id_pesanan = mysqli_insert_id($koneksi);
        mysqli_stmt_close($st);

        jadikanKolomTeks($koneksi, 'detail_pesanan', 'file_desain');
        $ada_detail = kolomTabel($koneksi, 'detail_pesanan');
        foreach ($items as $indeks => $it) {
            $catatan_desain = susunCatatan($it['spesifikasi'], $it['catatan']);
            if (!$kolom_alamat && $indeks === 0 && $alamat !== '') {
                $catatan_desain = trim('Alamat pengiriman: ' . $alamat . "\n" . $catatan_desain);
            }
            sisipDinamis($koneksi, 'detail_pesanan', $ada_detail, [
                'id_pesanan'  => ['id_pesanan'],
                'id_produk'   => ['id_produk'],
                'panjang'     => ['panjang'],
                'lebar'       => ['lebar'],
                'jumlah'      => ['jumlah', 'qty', 'kuantitas', 'jumlah_item', 'quantity'],
                'opsi_desain' => ['opsi_desain'],
                'biaya'       => ['biaya_desain_custom', 'biaya_desain'],
                'catatan'     => ['catatan_desain', 'catatan'],
                'file_desain' => ['file_desain'],
                'subtotal'    => ['subtotal', 'total_harga'],
            ], [
                'id_pesanan'  => intval($id_pesanan),
                'id_produk'   => intval($it['id_produk']),
                'panjang'     => (float) $it['panjang'],
                'lebar'       => (float) $it['lebar'],
                'jumlah'      => intval($it['jumlah']),
                'opsi_desain' => (string) $it['opsi_desain'],
                'biaya'       => (float) $it['biaya_desain'],
                'catatan'     => (string) $catatan_desain,
                'file_desain' => (string) $it['file_desain'],
                'subtotal'    => (float) $it['subtotal'],
            ], ['id_pesanan', 'id_produk', 'jumlah']);
        }

        $keterangan = 'Pesanan baru dibuat dengan pembayaran via ' . strtoupper($metode) . '.';
        $st = mysqli_prepare($koneksi, "INSERT INTO riwayat_status (id_pesanan, status, keterangan, diupdate_oleh) VALUES (?, 'Menunggu Pembayaran', ?, ?)");
        mysqli_stmt_bind_param($st, 'isi', $id_pesanan, $keterangan, $id_user);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);

        mysqli_commit($koneksi);
        return [$id_pesanan, $nomor];
    } catch (Throwable $e) {
        mysqli_rollback($koneksi);
        throw $e;
    }
}

function tampilkanSukses($nomor, $id_pesanan)
{
    $judul = json_encode('Pesanan Berhasil Dibuat!');
    $teks = json_encode('Nomor Invoice Anda: ' . $nomor);
    $tujuan = json_encode('detail_pesanan.php?id=' . intval($id_pesanan));
    echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script></head><body style='background-color:#f4f7f6;'><script>Swal.fire({title: $judul, text: $teks, icon: 'success', confirmButtonColor: '#2373F4', confirmButtonText: 'Selesaikan Pembayaran'}).then(() => { window.location.href = $tujuan; });</script></body></html>";
    exit();
}

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit();
}

if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
    keluar('Ukuran file melebihi batas server. Perkecil file desain Anda lalu coba lagi.');
}

$id_user = intval($_SESSION['id_user']);
$action = $_POST['action'] ?? '';

try {
    if ($action === 'keranjang' || $action === 'checkout') {
        $id_produk = intval($_POST['id_produk'] ?? 0);
        $panjang = floatval($_POST['panjang'] ?? 1);
        $lebar = floatval($_POST['lebar'] ?? 1);
        $qty = intval($_POST['qty'] ?? 1);
        $catatan = trim($_POST['catatan'] ?? '');
        $opsi_raw = $_POST['opsi_desain'] ?? 'upload_mandiri';
        $custom_dipilih = in_array($opsi_raw, ['custom_desain', 'custom'], true);
        $instruksi = trim(preg_replace('/\s+/', ' ', (string) ($_POST['instruksi_desain'] ?? '')));
        $jumlah_berkas = count(daftarBerkas($_FILES['file_desain'] ?? null));
        if (!$custom_dipilih && $jumlah_berkas === 0) { throw new Exception('Desain mandiri wajib mengunggah file desain.'); }
        if ($custom_dipilih && $instruksi === '') { throw new Exception('Instruksi desain wajib diisi untuk request custom.'); }
        $file_desain = simpanFileDesain($_FILES['file_desain'] ?? null);

        $item = susunItem(
            $koneksi, $id_produk, $panjang, $lebar, $qty,
            $_POST['spesifikasi'] ?? [], $opsi_raw, $catatan, $file_desain, $instruksi
        );

        if ($action === 'keranjang') {
            $spek_json = json_encode($item['spesifikasi'], JSON_UNESCAPED_UNICODE);
            $total_harga = $item['subtotal'] + $item['biaya_desain'];
            $ada_keranjang = pastikanKolomKeranjang($koneksi);
            sisipDinamis($koneksi, 'keranjang', $ada_keranjang, [
                'id_user'     => ['id_user'],
                'id_produk'   => ['id_produk'],
                'panjang'     => ['panjang'],
                'lebar'       => ['lebar'],
                'jumlah'      => ['jumlah', 'qty', 'kuantitas', 'jumlah_item', 'quantity'],
                'opsi_desain' => ['opsi_desain'],
                'bahan'       => ['bahan'],
                'model'       => ['model'],
                'spesifikasi' => ['spesifikasi_pilihan', 'spesifikasi', 'spesifikasi_json'],
                'file_desain' => ['file_desain'],
                'catatan'     => ['catatan', 'catatan_desain'],
                'total'       => ['total_harga', 'subtotal', 'total'],
            ], [
                'id_user'     => $id_user,
                'id_produk'   => intval($item['id_produk']),
                'panjang'     => (float) $item['panjang'],
                'lebar'       => (float) $item['lebar'],
                'jumlah'      => intval($item['jumlah']),
                'opsi_desain' => (string) $item['opsi_desain'],
                'bahan'       => cariSpek($item['spesifikasi'], 'bahan'),
                'model'       => cariSpek($item['spesifikasi'], 'model'),
                'spesifikasi' => (string) $spek_json,
                'file_desain' => (string) $item['file_desain'],
                'catatan'     => (string) $item['catatan'],
                'total'       => (float) $total_harga,
            ], ['id_user', 'id_produk', 'jumlah', 'total']);
            keluar('Produk berhasil dimasukkan ke keranjang.', 'keranjang.php');
        }

        $pengiriman = (($_POST['pengiriman'] ?? '') === 'kirim_ojol') ? 'kirim_ojol' : 'ambil_sendiri';
        $alamat = trim($_POST['alamat_pengiriman'] ?? '');
        if ($pengiriman === 'kirim_ojol' && $alamat === '') {
            $alamat = alamatProfil($koneksi, $id_user);
        }
        if ($pengiriman === 'kirim_ojol' && $alamat === '') {
            keluar('Alamat pengiriman wajib diisi. Isi alamat di form atau di halaman profil.');
        }
        if ($pengiriman !== 'kirim_ojol') { $alamat = ''; }

        $metode = petaMetodeBayar($_POST['metode_pembayaran'] ?? '');
        list($id_pesanan, $nomor) = buatPesanan($koneksi, $id_user, [$item], $pengiriman, $alamat, $metode);
        tampilkanSukses($nomor, $id_pesanan);
    }

    $alamat = trim($_POST['alamat'] ?? '');
    if ($alamat === '') { $alamat = alamatProfil($koneksi, $id_user); }
    if ($alamat === '') { keluar('Alamat pengiriman wajib diisi. Isi alamat di form atau di halaman profil.'); }
    $metode = petaMetodeBayar($_POST['metode_pembayaran'] ?? '');

    $mode_pilih = isset($_POST['mode_pilih']);
    $pilih = [];
    if (isset($_POST['pilih']) && is_array($_POST['pilih'])) {
        foreach ($_POST['pilih'] as $nilai_pilih) {
            $nilai_pilih = intval($nilai_pilih);
            if ($nilai_pilih > 0) { $pilih[] = $nilai_pilih; }
        }
        $pilih = array_values(array_unique($pilih));
    }
    if ($mode_pilih && empty($pilih)) { keluar('Pilih minimal satu produk untuk di-checkout.'); }
    $filter_id = empty($pilih) ? '' : ' AND id_keranjang IN (' . implode(',', $pilih) . ')';

    $st = mysqli_prepare($koneksi, "SELECT * FROM keranjang WHERE id_user = ?$filter_id ORDER BY id_keranjang ASC");
    mysqli_stmt_bind_param($st, 'i', $id_user);
    mysqli_stmt_execute($st);
    $hasil = mysqli_stmt_get_result($st);
    $items = [];
    while ($row = mysqli_fetch_assoc($hasil)) {
        $spek = json_decode((string) ambilNilai($row, ['spesifikasi_pilihan', 'spesifikasi', 'spesifikasi_json'], ''), true);
        if (!is_array($spek)) { $spek = []; }
        if (empty($spek)) {
            $bahan_lama = (string) ambilNilai($row, ['bahan'], '');
            $model_lama = (string) ambilNilai($row, ['model'], '');
            if ($bahan_lama !== '') { $spek['Bahan'] = $bahan_lama; }
            if ($model_lama !== '') { $spek['Model'] = $model_lama; }
        }
        $custom = (isset($spek['Opsi desain']) && stripos($spek['Opsi desain'], 'custom') !== false)
            || stripos((string) ambilNilai($row, ['opsi_desain'], ''), 'custom') !== false;
        $biaya = $custom ? 50000 : 0;
        $items[] = [
            'id_produk'    => intval($row['id_produk']),
            'panjang'      => (float) $row['panjang'],
            'lebar'        => (float) $row['lebar'],
            'jumlah'       => intval(ambilNilai($row, ['jumlah', 'qty', 'kuantitas', 'jumlah_item', 'quantity'], 1)),
            'subtotal'     => max((float) ambilNilai($row, ['total_harga', 'subtotal', 'total'], 0) - $biaya, 0),
            'biaya_desain' => $biaya,
            'opsi_desain'  => $custom ? 'custom_desain' : 'upload_mandiri',
            'file_desain'  => (string) ambilNilai($row, ['file_desain'], ''),
            'catatan'      => (string) ambilNilai($row, ['catatan', 'catatan_desain'], ''),
            'spesifikasi'  => $spek,
        ];
    }
    mysqli_stmt_close($st);

    if (empty($items)) { keluar('Keranjang Anda masih kosong.', 'index.php'); }

    list($id_pesanan, $nomor) = buatPesanan($koneksi, $id_user, $items, 'kirim_ojol', $alamat, $metode);

    $st = mysqli_prepare($koneksi, "DELETE FROM keranjang WHERE id_user = ?$filter_id");
    mysqli_stmt_bind_param($st, 'i', $id_user);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);

    tampilkanSukses($nomor, $id_pesanan);
} catch (Throwable $e) {
    keluar('Gagal memproses pesanan: ' . $e->getMessage());
}