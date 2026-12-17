<?php
require 'lib/aws/aws-autoloader.php';

// ===== KONFIGURASI (sesuaikan) =====
$db = new PDO('mysql:host=localhost;dbname=lks_db', 'admin', '1234567890');
$bucket = 'lks-s3-';
$s3 = new Aws\S3\S3Client([
    'region'  => 'us-east-1',
    'version' => 'latest',
    'credentials' => [
        'key'    => 'key',
        'secret' => 'secret',
        'token'  => 'token', // hanya untuk kredensial sementara
    ],
    // Kosongkan jika EC2 memakai IAM Role. Jika tidak, aktifkan:
    // 'credentials' => ['key' => '...', 'secret' => '...', 'token' => '...'],
]);
// ===================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? null;

    // Ambil data lama (untuk edit & hapus)
    $q = $db->prepare('SELECT s3_key FROM images WHERE id = ?');
    $q->execute([$id]);
    $oldKey = $q->fetchColumn();

    if (isset($_POST['delete'])) {
        if ($oldKey) {
            $s3->deleteObject(['Bucket' => $bucket, 'Key' => $oldKey]);
            $db->prepare('DELETE FROM images WHERE id = ?')->execute([$id]);
        }
    } else {
        $key = $oldKey;
        $tmp = $_FILES['file']['tmp_name'] ?? '';

        // Upload file baru (wajib saat tambah, opsional saat edit)
        if ($tmp) {
            $info = getimagesize($tmp) or exit('File harus berupa gambar');
            $key = uniqid() . image_type_to_extension($info[2]);
            $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'SourceFile' => $tmp, 'ContentType' => $info['mime']]);
        }
        if (!$key) exit('Gambar belum dipilih atau ukurannya terlalu besar');

        if ($oldKey) {
            $db->prepare('UPDATE images SET title = ?, s3_key = ? WHERE id = ?')->execute([$_POST['title'], $key, $id]);
            if ($key !== $oldKey) $s3->deleteObject(['Bucket' => $bucket, 'Key' => $oldKey]);
        } else {
            $db->prepare('INSERT INTO images (title, s3_key) VALUES (?, ?)')->execute([$_POST['title'], $key]);
        }
    }
    header('Location: index.php');
    exit;
}
?>
<h2>Upload Gambar</h2>
<form method="post" enctype="multipart/form-data">
    <input name="title" placeholder="Judul" required>
    <input type="file" name="file" accept="image/*" required>
    <button>Upload</button>
</form>
<hr>
<?php foreach ($db->query('SELECT * FROM images ORDER BY id DESC') as $row):
    $cmd = $s3->getCommand('GetObject', ['Bucket' => $bucket, 'Key' => $row['s3_key']]);
    $url = $s3->createPresignedRequest($cmd, '+1 hour')->getUri();
?>
    <form method="post" enctype="multipart/form-data">
        <img src="<?= htmlspecialchars($url) ?>" width="150"><br>
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <input name="title" value="<?= htmlspecialchars($row['title']) ?>" required>
        <input type="file" name="file" accept="image/*">
        <button name="update">Simpan</button>
        <button name="delete" formnovalidate onclick="return confirm('Hapus gambar ini?')">Hapus</button>
    </form>
    <br>
<?php endforeach ?>