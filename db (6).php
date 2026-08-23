<?php
// ========== ОТКЛЮЧАЕМ ВЫВОД ОШИБОК ==========
error_reporting(E_ALL);
ini_set('display_errors', 0);

// ========== ПОДКЛЮЧЕНИЕ К БД ==========
$db_host = 'localhost';
$db_user = 'u82299';
$db_pass = '3887874';
$db_name = 'u82299';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '+03:00'");

    // ========== СОЗДАНИЕ ТАБЛИЦ ==========
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS application (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        full_name VARCHAR(150) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        email VARCHAR(100) NOT NULL,
        birth_date DATE NOT NULL,
        gender ENUM('male','female') NOT NULL,
        biography TEXT,
        contract_accepted TINYINT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        login VARCHAR(50) UNIQUE,
        password_hash VARCHAR(255),
        password VARCHAR(50),
        PRIMARY KEY(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Добавляем колонки, если их нет
    $check = $pdo->query("SHOW COLUMNS FROM application LIKE 'login'");
    if ($check->rowCount() == 0) {
        $pdo->exec("ALTER TABLE application ADD COLUMN login VARCHAR(50) UNIQUE");
        $pdo->exec("ALTER TABLE application ADD COLUMN password_hash VARCHAR(255)");
        $pdo->exec("ALTER TABLE application ADD COLUMN password VARCHAR(50)");
    }

    $check = $pdo->query("SHOW COLUMNS FROM application LIKE 'password'");
    if ($check->rowCount() == 0) {
        $pdo->exec("ALTER TABLE application ADD COLUMN password VARCHAR(50)");
    }

    // Таблица language
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS language (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(50) NOT NULL UNIQUE,
        PRIMARY KEY(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Таблица application_language
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS application_language (
        language_id INT UNSIGNED NOT NULL,
        application_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (application_id, language_id),
        FOREIGN KEY (application_id) REFERENCES application(id) ON DELETE CASCADE,
        FOREIGN KEY (language_id) REFERENCES language(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Таблица admin
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS admin (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        login VARCHAR(50) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        PRIMARY KEY(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Создаём админа по умолчанию
    $stmt = $pdo->query("SELECT COUNT(*) FROM admin");
    if ($stmt->fetchColumn() == 0) {
        $default_login = 'admin';
        $default_password = 'admin123';
        $hash = password_hash($default_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO admin (login, password_hash) VALUES (?, ?)");
        $stmt->execute([$default_login, $hash]);
    }

    // ====== ЗАПОЛНЯЕМ СПРАВОЧНИК МОДЕЛЯМИ OMODA ======
    $stmt = $pdo->query("SELECT COUNT(*) FROM language");
    if ($stmt->fetchColumn() == 0) {
        $models = ['OMODA S5', 'OMODA C7', 'OMODA S5 GT', 'OMODA C5'];
        $stmt = $pdo->prepare("INSERT INTO language (name) VALUES (?)");
        foreach ($models as $model) {
            $stmt->execute([$model]);
        }
    }

} catch (PDOException $e) {
    error_log("DB Error: " . $e->getMessage());
    die("Произошла ошибка. Попробуйте позже.");
}

// ========== ФУНКЦИЯ ДЛЯ БЕЗОПАСНОГО ВЫВОДА ==========
function e($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

// ========== CSRF ФУНКЦИИ ==========
function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ========== ФУНКЦИИ ДЛЯ РАБОТЫ С АНКЕТАМИ ==========

function getAllApplications() {
    global $pdo;
    $sql = "
        SELECT 
            a.*,
            GROUP_CONCAT(l.name ORDER BY l.name SEPARATOR ', ') AS models
        FROM application a
        LEFT JOIN application_language al ON a.id = al.application_id
        LEFT JOIN language l ON al.language_id = l.id
        GROUP BY a.id
        ORDER BY a.created_at DESC
    ";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function getApplicationById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM application WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getApplicationModels($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT l.name FROM application_language al JOIN language l ON al.language_id = l.id WHERE al.application_id = ?");
    $stmt->execute([$id]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function updateApplicationAdmin($id, $data) {
    global $pdo;
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("
        UPDATE application SET
            full_name = ?, phone = ?, email = ?, birth_date = ?,
            gender = ?, biography = ?, contract_accepted = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $data['full_name'],
        $data['phone'],
        $data['email'],
        $data['birth_date'],
        $data['gender'],
        $data['biography'],
        $data['contract_accepted'],
        $id
    ]);
    $pdo->prepare("DELETE FROM application_language WHERE application_id = ?")->execute([$id]);
    $stmtLang = $pdo->prepare("INSERT INTO application_language (application_id, language_id) VALUES (?, (SELECT id FROM language WHERE name = ?))");
    foreach ($data['models'] as $model) {
        $stmtLang->execute([$id, $model]);
    }
    $pdo->commit();
}

function deleteApplication($id) {
    global $pdo;
    $stmt = $pdo->prepare("DELETE FROM application WHERE id = ?");
    $stmt->execute([$id]);
}

function getLanguageStats() {
    global $pdo;
    $sql = "
        SELECT l.name, COUNT(al.application_id) AS cnt
        FROM language l
        LEFT JOIN application_language al ON l.id = al.language_id
        GROUP BY l.id, l.name
        ORDER BY cnt DESC
    ";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

// ========== ФУНКЦИИ ДЛЯ АДМИНИСТРАТОРА ==========
function authenticateAdminSession($login, $password) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT id, password_hash FROM admin WHERE login = ?");
    $stmt->execute([$login]);
    $admin = $stmt->fetch();
    if ($admin && password_verify($password, $admin['password_hash'])) {
        return $admin['id'];
    }
    return false;
}

function getAdminById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT login FROM admin WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

// ========== ФУНКЦИИ ДЛЯ ПОЛЬЗОВАТЕЛЕЙ ==========
function generateLogin($id) {
    return 'user_' . $id;
}

function generatePassword($length = 8) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    return substr(str_shuffle($chars), 0, $length);
}

function insertApplication($data) {
    global $pdo;
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("
        INSERT INTO application (full_name, phone, email, birth_date, gender, biography, contract_accepted)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $data['full_name'],
        $data['phone'],
        $data['email'],
        $data['birth_date'],
        $data['gender'],
        $data['biography'],
        $data['contract_accepted']
    ]);
    $id = $pdo->lastInsertId();
    $login = generateLogin($id);
    $password = generatePassword();
    $hash = password_hash($password, PASSWORD_DEFAULT);
    
    $stmt = $pdo->prepare("UPDATE application SET login = ?, password_hash = ?, password = ? WHERE id = ?");
    $stmt->execute([$login, $hash, $password, $id]);

    $stmtLang = $pdo->prepare("INSERT INTO application_language (application_id, language_id) VALUES (?, (SELECT id FROM language WHERE name = ?))");
    foreach ($data['models'] as $model) {
        $stmtLang->execute([$id, $model]);
    }
    $pdo->commit();
    return ['id' => $id, 'login' => $login, 'password' => $password];
}

function checkBirthDate($value) {
    $date = DateTime::createFromFormat('Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) return false;
    return $date <= new DateTime();
}
?>