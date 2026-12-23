<?php


require_once __DIR__ . '/bootstrap.php';

// User must be authenticated to upload
$user = requireAuth();
validateCsrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse('error', null, 'POST request required for upload.', 405);
}

// 1. Check if uploaded via multipart/form-data
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $file = $_FILES['image'];
    $maxSize = 10 * 1024 * 1024; // 10MB limit

    if ($file['size'] > $maxSize) {
        sendResponse('error', null, 'File size exceeds maximum 10MB limit.', 400);
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        'image/avif' => 'avif'
    ];

    if (!isset($allowedMimes[$mime])) {
        sendResponse('error', null, 'Invalid image format. Supported formats: JPG, PNG, WEBP, GIF, AVIF.', 400);
    }

    $ext = $allowedMimes[$mime];
    $filename = 'mcd_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $targetDir = dirname(__DIR__, 2) . '/public/uploads';

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $targetPath = $targetDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        sendResponse('error', null, 'Failed to save uploaded file to storage.', 500);
    }

    $publicUrl = './uploads/' . $filename;
    sendResponse('success', ['url' => $publicUrl, 'filename' => $filename], 'Image uploaded successfully from device.');
}

// 2. Check if uploaded via Base64 JSON payload
$input = getJsonInput();
if (!empty($input['base64_data'])) {
    $data = $input['base64_data'];
    
    if (is_string($data) && preg_match('/^data:image\/\w+;base64,/', $data)) {
        $data = base64_decode(substr($data, strpos($data, ',') + 1), true);
        if ($data === false) {
            sendResponse('error', null, 'Base64 decoding failed.', 400);
        }

        // Same rules as a normal upload: max 10MB, and the real content must be an allowed image
        if (strlen($data) > 10 * 1024 * 1024) {
            sendResponse('error', null, 'File size exceeds maximum 10MB limit.', 400);
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_buffer($finfo, $data);
        finfo_close($finfo);
        $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif'];
        if (!isset($allowedMimes[$mime])) {
            sendResponse('error', null, 'Invalid image format. Supported formats: JPG, PNG, WEBP, GIF, AVIF.', 400);
        }
        $ext = $allowedMimes[$mime];

        $filename = 'mcd_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $targetDir = dirname(__DIR__, 2) . '/public/uploads';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $targetPath = $targetDir . '/' . $filename;
        file_put_contents($targetPath, $data);

        $publicUrl = './uploads/' . $filename;
        sendResponse('success', ['url' => $publicUrl, 'filename' => $filename], 'Image uploaded successfully from device.');
    } else {
        sendResponse('error', null, 'Invalid base64 data format.', 400);
    }
}

sendResponse('error', null, 'No image file or base64 data was received.', 400);
