<?php
// Settings
$uploadDir = __DIR__ . '/uploads/';
$rustBinary = __DIR__ . '/target/release/ipcli'; // Path to compiled binary (crate name is `ipcli`)

// Ensure upload directory exists
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$processedImage = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['image'])) {
    $file = $_FILES['image'];
    $operation = $_POST['operation'] ?? 'blur';
    $value = $_POST['value'] ?? null; // optional

    // 1. Move uploaded file to a safe location
    $filename = basename($file['name']);
    $targetPath = $uploadDir . $filename;

    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        // 2. Build the Rust Command
        // Syntax: ./ipcli -o <operation> -v <value> -i <input_file>
        // Only include -v when a value is provided.
        $cmdParts = [];
        $cmdParts[] = escapeshellcmd($rustBinary);
        $cmdParts[] = '-o';
        $cmdParts[] = escapeshellarg($operation);
        if ($value !== null && $value !== '') {
            $cmdParts[] = '-v';
            $cmdParts[] = escapeshellarg($value);
        }
        $cmdParts[] = '-i';
        $cmdParts[] = escapeshellarg($targetPath);
        // join with spaces and capture stderr
        $cmd = implode(' ', $cmdParts) . ' 2>&1';

        // 3. Execute the Rust Binary
        $output = [];
        $returnCode = 0;
        exec($cmd, $output, $returnCode);

        // 4. Find the output file robustly
        $pathInfo = pathinfo($targetPath);
        $base = $pathInfo['filename'];
        $ext = $pathInfo['extension'];

        // Look for files in uploads that start with the original base name and have the same extension
        $pattern = $uploadDir . $base . '*' . '.' . $ext;
        $candidates = glob($pattern);

        // Remove the original uploaded file from candidates
        $candidates = array_filter($candidates, function($p) use ($targetPath) {
            return realpath($p) !== realpath($targetPath);
        });

        if (!empty($candidates)) {
            // pick the most recently modified candidate (likely the processed one)
            usort($candidates, function($a, $b) {
                return filemtime($b) - filemtime($a);
            });
            $outputPath = $candidates[0];
            if (file_exists($outputPath)) {
                $processedImage = 'uploads/' . basename($outputPath);
            } else {
                $error = "Processing failed: output file not found. Rust output: " . implode("\n", $output);
            }
        } else {
            $error = "Processing failed. Rust output: " . implode("\n", $output);
        }
    } else {
        $error = "Failed to upload file.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ImageProcessorSystem - PHP + Rust Image Processor</title>
    <style>
        body { font-family: sans-serif; max-width: 900px; margin: 2rem auto; padding: 0 1rem; }
        .container { display: flex; gap: 2rem; flex-wrap: wrap; }
        .box { flex: 1; min-width: 280px; border: 1px solid #ccc; padding: 1rem; border-radius: 8px; }
        img { max-width: 100%; height: auto; margin-top: 1rem; }
        .error { color: #7a0b0b; background: #fee; padding: 1rem; border-radius: 4px; }
        button { background: #2d6cdf; color: white; border: none; padding: 0.5rem 1rem; cursor: pointer; }
        button:hover { background: #245bb0; }
        label { font-weight: 600; }
    </style>
</head>
<body>
    <h1>⚡ ImageProcessorSystem — PHP + Rust Image Processor</h1>

    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="container">
        <div class="box">
            <h3>1. Upload Image</h3>
            <form method="POST" enctype="multipart/form-data">
                <p>
                    <label>Choose Image:</label><br>
                    <input type="file" name="image" accept="image/*" required>
                </p>
                <p>
                    <label>Operation:</label><br>
                    <select name="operation">
                        <option value="blur">Blur</option>
                        <option value="invert">Invert Colors</option>
                        <option value="grayscale">Grayscale</option>
                        <option value="thumbnail">Thumbnail</option>
                        <option value="copy">Copy</option>
                        <option value="average">Average Color</option>
                        <option value="histogram">Histogram (RGB)</option>
                        <option value="histogramGrayscale">Histogram (Grayscale)</option>
                        <option value="binaryTreshold">Binary Threshold</option>
                    </select>
                </p>
                <p>
                    <label>Value (if applicable):</label><br>
                    <input type="text" name="value" value="5.0" placeholder="e.g. 4.0 or 96">
                </p>
                <button type="submit">Process with Rust</button>
            </form>
        </div>

        <?php if ($processedImage): ?>
        <div class="box">
            <h3>2. Rust Result</h3>
            <p>Processed result</p>
            <a href="<?= htmlspecialchars($processedImage) ?>" target="_blank">
                <img src="<?= htmlspecialchars($processedImage) ?>" alt="Processed Result">
            </a>
        </div>
        <?php endif; ?>
    </div>

    <footer style="margin-top:2rem; font-size:0.9rem; color:#666;">
        <p>Note: Ensure the Rust binary exists at <code><?= htmlspecialchars($rustBinary) ?></code> and is executable. Run from the project root:</p>
        <pre>cargo build --release</pre>
    </footer>
</body>
</html>
