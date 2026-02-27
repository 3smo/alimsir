<?php
// submit.php
error_reporting(0);
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

// --- CONFIGURATION ---
$baseDir = "DataFolder";
$studentFile = $baseDir . "/StudentDetails.csv"; 
$schoolFile = $baseDir . "/SchoolNamesAndClasses.csv";
$adminFile = $baseDir . "/Admin.csv";
$templateFile = $baseDir . "/id_card_template.jpg";

if (!file_exists($baseDir)) { mkdir($baseDir, 0777, true); }

if (!file_exists($adminFile)) {
    $fp = fopen($adminFile, 'w');
    fputcsv($fp, ['admin123']);
    fclose($fp);
}

function sendJson($status, $data = null) {
    echo json_encode(['status' => $status, 'data' => $data]);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. UPLOAD TEMPLATE
if ($action === 'upload_template') {
    if (isset($_FILES['template_file']) && $_FILES['template_file']['error'] === UPLOAD_ERR_OK) {
        $check = getimagesize($_FILES["template_file"]["tmp_name"]);
        if($check !== false) {
            if (file_exists($templateFile)) { unlink($templateFile); } 
            if (move_uploaded_file($_FILES['template_file']['tmp_name'], $templateFile)) {
                sendJson('success', 'Template Replaced Successfully!');
            } else { sendJson('error', 'Failed to save template.'); }
        } else { sendJson('error', 'File is not an image.'); }
    } else { sendJson('error', 'No file uploaded.'); }
}

// 2. CHECK TEMPLATE
if ($action === 'check_template') {
    if (file_exists($templateFile)) {
        sendJson('success', $templateFile . '?t=' . time());
    } else { sendJson('error', 'No template found'); }
}

// 3. CHANGE PASSWORD
if ($action === 'change_password') {
    $oldPass = $_POST['old_pass'] ?? '';
    $newPass = $_POST['new_pass'] ?? '';
    $currentPass = '';
    if (file_exists($adminFile)) {
        $handle = fopen($adminFile, "r");
        $data = fgetcsv($handle);
        $currentPass = $data[0] ?? '';
        fclose($handle);
    }
    if (trim($oldPass) !== trim($currentPass)) sendJson('error', 'Old Password is incorrect.');
    $fp = fopen($adminFile, 'w');
    fputcsv($fp, [$newPass]);
    fclose($fp);
    sendJson('success', 'Password updated successfully!');
}

// 4. UPLOAD SCHOOL CSV
if ($action === 'upload_school_csv') {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
        if (move_uploaded_file($_FILES['csv_file']['tmp_name'], $schoolFile)) sendJson('success', 'School List Updated!');
        else sendJson('error', 'Failed to save file.');
    } else sendJson('error', 'No file uploaded.');
}

// 5. GET SCHOOL DATA
if ($action === 'get_school_data') {
    $schoolData = [];
    if (file_exists($schoolFile)) {
        $handle = fopen($schoolFile, "r");
        while (($data = fgetcsv($handle)) !== FALSE) {
            if (!empty($data[0]) && !empty($data[1])) {
                $school = trim($data[0]); $class = trim($data[1]);
                if (!isset($schoolData[$school])) $schoolData[$school] = [];
                if (!in_array($class, $schoolData[$school])) $schoolData[$school][] = $class;
            }
        }
        fclose($handle);
    }
    sendJson('success', $schoolData);
}

// 6. SEARCH STUDENT
if ($action === 'search_student') {
    $mobile = $_POST['mobile'] ?? ''; $roll = $_POST['roll'] ?? '';
    $found = null;
    if (file_exists($studentFile)) {
        $handle = fopen($studentFile, "r");
        while (($row = fgetcsv($handle)) !== FALSE) {
            if (isset($row[3]) && isset($row[5]) && trim($row[3]) == trim($roll) && trim($row[5]) == trim($mobile)) {
                $found = ['School'=>$row[1], 'Class'=>$row[2], 'Roll'=>$row[3], 'Name'=>$row[4], 'Mobile'=>$row[5], 'Blood'=>$row[6], 'Photo'=>$row[7]];
                break; 
            }
        }
        fclose($handle);
    }
    if ($found) sendJson('success', $found); else sendJson('error', 'No student found.');
}

// 7. ADMIN VIEW ALL
if ($action === 'admin_view') {
    $password = $_POST['password'] ?? '';
    $realPass = '';
    if (file_exists($adminFile)) {
        $handle = fopen($adminFile, "r"); $data = fgetcsv($handle); $realPass = $data[0] ?? ''; fclose($handle);
    }
    if (trim($password) !== trim($realPass)) sendJson('error', 'Invalid Password');
    $allData = [];
    if (file_exists($studentFile)) {
        $handle = fopen($studentFile, "r");
        while (($row = fgetcsv($handle)) !== FALSE) { $allData[] = $row; }
        fclose($handle);
    }
    sendJson('success', ['rows' => $allData]);
}

// 8. DOWNLOADS
if ($action === 'download_zip') {
    $photoDir = $baseDir . "/Photos"; $zipFilename = "Photos.zip";
    if (!file_exists($photoDir)) die("No photos.");
    $zip = new ZipArchive();
    if ($zip->open($zipFilename, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($photoDir), RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($files as $name => $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen(realpath($photoDir)) + 1);
                $zip->addFile($filePath, $relativePath);
            }
        }
        $zip->close();
        header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="'.$zipFilename.'"');
        header('Content-Length: ' . filesize($zipFilename)); readfile($zipFilename); unlink($zipFilename); exit;
    }
}
if ($action === 'download_excel') {
    if (file_exists($studentFile)) {
        header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename=Students.csv');
        readfile($studentFile); exit;
    }
}

// 9. REGISTER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $school = preg_replace('/[^a-zA-Z0-9 ]/', '', $_POST['school']);
    $class  = preg_replace('/[^a-zA-Z0-9 ]/', '', $_POST['class']);
    $roll   = intval($_POST['roll']);
    $name   = htmlspecialchars($_POST['name']);
    $mobile = htmlspecialchars($_POST['mobile']);
    $blood  = htmlspecialchars($_POST['blood']);

    if (file_exists($studentFile)) {
        $handle = fopen($studentFile, "r");
        while (($data = fgetcsv($handle)) !== FALSE) {
            if (isset($data[1]) && $data[1] == $school && $data[2] == $class && $data[3] == $roll) {
                fclose($handle); sendJson('error', "Duplicate: Roll $roll exists in $class.");
            }
        }
        fclose($handle);
    }

    $photoDir = $baseDir . "/Photos/" . str_replace(' ', '_', $school) . "/" . str_replace(' ', '_', $class) . "/";
    if (!file_exists($photoDir)) { mkdir($photoDir, 0777, true); }
    $photoName = $roll . "_" . preg_replace('/[^a-zA-Z0-9]/', '', $name) . "_" . time() . ".jpg";
    $targetPath = $photoDir . $photoName;

    if (isset($_FILES['photo']) && move_uploaded_file($_FILES['photo']['tmp_name'], $targetPath)) {
        $fp = fopen($studentFile, 'a');
        if (filesize($studentFile) == 0) fputcsv($fp, ['Date','School','Class','Roll','Name','Mobile','Blood','Photo']);
        fputcsv($fp, [date('Y-m-d H:i:s'), $school, $class, $roll, $name, $mobile, $blood, $targetPath]);
        fclose($fp); sendJson('success', 'Student Saved!');
    } else sendJson('error', 'Photo upload failed.');
}
?>
