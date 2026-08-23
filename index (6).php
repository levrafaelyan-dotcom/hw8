<?php
// ========== ОТКЛЮЧАЕМ КЭШИРОВАНИЕ (исправляет ERR_CACHE_MISS) ==========
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

session_start();
require_once 'db.php';

// ========== ОПРЕДЕЛЕНИЕ ПОЛЕЙ ==========
$fields = [
    'full_name' => [
        'label' => 'ФИО',
        'required' => true,
        'regex' => '/^[a-zA-Zа-яА-ЯёЁ\s\-]{2,150}$/u',
        'error' => 'Только буквы, пробелы и дефисы, от 2 до 150 символов.',
        'placeholder' => 'Иванов Иван Иванович'
    ],
    'phone' => [
        'label' => 'Телефон',
        'required' => true,
        'regex' => '/^[\+\d\s\-\(\)]{7,20}$/',
        'error' => 'От 7 до 20 символов (цифры, +, -, пробелы, скобки).',
        'placeholder' => '+7 (999) 123-45-67'
    ],
    'email' => [
        'label' => 'E-mail',
        'required' => true,
        'regex' => '/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/',
        'error' => 'Некорректный email адрес.',
        'placeholder' => 'ivanov@example.com'
    ],
    'birth_date' => [
        'label' => 'Дата рождения',
        'required' => true,
        'regex' => '/^\d{4}-\d{2}-\d{2}$/',
        'validate_extra' => 'checkBirthDate',
        'error' => 'Дата рождения не может быть в будущем.',
        'placeholder' => 'ГГГГ-ММ-ДД'
    ],
    'gender' => [
        'label' => 'Пол',
        'required' => true,
        'regex' => '/^(male|female)$/',
        'error' => 'Выберите пол.',
        'type' => 'radio'
    ],
    // ====== ИЗМЕНЕНО: ВМЕСТО ЯЗЫКОВ ПРОГРАММИРОВАНИЯ – МОДЕЛИ OMODA ======
    'models' => [
        'label' => 'Интересующие модели OMODA',
        'required' => true,
        'is_array' => true,
        'error' => 'Выберите хотя бы одну модель.',
        'options' => ['OMODA S5', 'OMODA C7', 'OMODA S5 GT', 'OMODA C5']
    ],
    'biography' => [
        'label' => 'Биография',
        'required' => false,
        'regex' => '/^.{0,5000}$/s',
        'error' => 'Не более 5000 символов.',
        'placeholder' => 'Расскажите о своих проектах и достижениях...',
        'type' => 'textarea'
    ],
    'contract_accepted' => [
        'label' => 'Согласие с условиями',
        'required' => true,
        'regex' => '/^1$/',
        'error' => 'Необходимо принять условия обработки данных.',
        'type' => 'checkbox'
    ]
];

// ========== CSRF ТОКЕН ==========
$csrf_token = generateCsrfToken();

// ========== ОБРАБОТКА POST-ЗАПРОСОВ ==========
$showErrors = [];
$showErrorFields = [];
$showOldData = [];
$successMessage = null;
$generatedCredentials = null;
$isAuthorized = false;
$currentApplication = null;

// 1. Вход пользователя
if (isset($_POST['login_action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    }
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($login && $password) {
        $stmt = $pdo->prepare("SELECT id, password_hash FROM application WHERE login = ?");
        $stmt->execute([$login]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['id'];
            session_regenerate_id(true);
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        } else {
            $loginError = 'Неверный логин или пароль.';
        }
    }
}

// 2. Выход
if (isset($_GET['logout_user'])) {
    session_destroy();
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// 3. Проверка авторизации
if (isset($_SESSION['user_id'])) {
    $isAuthorized = true;
    $currentApplication = getApplicationById($_SESSION['user_id']);
    if ($currentApplication) {
        $currentApplication['languages'] = getApplicationLanguages($_SESSION['user_id']);
    } else {
        session_destroy();
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    }
}

// 4. Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['login_action'])) {
    // ========== CSRF ЗАЩИТА ==========
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        // При ошибке CSRF просто редиректим на GET (без ошибки)
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    }

    $formData = [];
    $errors = [];
    $errorFields = [];

    foreach ($fields as $fieldName => $fieldInfo) {
        if ($fieldInfo['is_array'] ?? false) {
            $formData[$fieldName] = $_POST[$fieldName] ?? [];
        } else {
            $formData[$fieldName] = trim($_POST[$fieldName] ?? '');
        }
    }

    // Валидация
    foreach ($fields as $fieldName => $fieldInfo) {
        $value = $formData[$fieldName];
        $isRequired = $fieldInfo['required'] ?? false;
        $isArray = $fieldInfo['is_array'] ?? false;

        if ($isRequired) {
            if ($isArray) {
                if (empty($value)) {
                    $errors[$fieldName] = 'Поле обязательно для заполнения.';
                    $errorFields[] = $fieldName;
                    continue;
                }
            } else {
                if ($value === '') {
                    $errors[$fieldName] = 'Поле обязательно для заполнения.';
                    $errorFields[] = $fieldName;
                    continue;
                }
            }
        }

        if (!$isRequired && $value === '') {
            continue;
        }

        if ($isArray) {
            $valid = true;
            foreach ($value as $lang) {
                if (!in_array($lang, $fieldInfo['options'])) {
                    $valid = false;
                    break;
                }
            }
            if (!$valid || empty($value)) {
                $errors[$fieldName] = $fieldInfo['error'];
                $errorFields[] = $fieldName;
            }
            continue;
        }

        if (isset($fieldInfo['regex']) && !preg_match($fieldInfo['regex'], $value)) {
            $errors[$fieldName] = $fieldInfo['error'];
            $errorFields[] = $fieldName;
            continue;
        }

        if (isset($fieldInfo['validate_extra'])) {
            if (!$fieldInfo['validate_extra']($value)) {
                $errors[$fieldName] = $fieldInfo['error'];
                $errorFields[] = $fieldName;
            }
        }
    }

    if (!empty($errors)) {
        $showErrors = $errors;
        $showErrorFields = $errorFields;
        $showOldData = $formData;
    } else {
        if ($isAuthorized && $currentApplication) {
            try {
                updateApplicationAdmin($currentApplication['id'], $formData);
                $successMessage = "✅ Данные успешно обновлены!";
                $currentApplication = getApplicationById($_SESSION['user_id']);
                if ($currentApplication) {
                    $currentApplication['languages'] = getApplicationLanguages($_SESSION['user_id']);
                }
            } catch (Exception $e) {
                $showErrors['database'] = 'Ошибка обновления: ' . $e->getMessage();
            }
        } else {
            try {
                $result = insertApplication($formData);
                foreach ($formData as $fieldName => $value) {
                    if (is_array($value)) {
                        setcookie($fieldName, implode(',', $value), time() + 365 * 24 * 3600, '/');
                    } else {
                        setcookie($fieldName, $value, time() + 365 * 24 * 3600, '/');
                    }
                }
                $successMessage = "✅ Анкета сохранена! Ваши данные для входа:";
                $generatedCredentials = [
                    'login' => $result['login'],
                    'password' => $result['password']
                ];
                $showOldData = [];
            } catch (Exception $e) {
                $showErrors['database'] = 'Ошибка сохранения: ' . $e->getMessage();
            }
        }
    }
}

// ========== GET: ОТОБРАЖЕНИЕ ФОРМЫ ==========
$fieldValues = [];
if ($isAuthorized && $currentApplication) {
    foreach ($fields as $fieldName => $fieldInfo) {
        if ($fieldInfo['is_array'] ?? false) {
            $fieldValues[$fieldName] = $currentApplication['languages'] ?? [];
        } else {
            $fieldValues[$fieldName] = $currentApplication[$fieldName] ?? '';
        }
    }
} elseif (!empty($showOldData)) {
    $fieldValues = $showOldData;
} else {
    foreach ($fields as $fieldName => $fieldInfo) {
        if (isset($_COOKIE[$fieldName])) {
            if ($fieldInfo['is_array'] ?? false) {
                $fieldValues[$fieldName] = explode(',', $_COOKIE[$fieldName]);
            } else {
                $fieldValues[$fieldName] = $_COOKIE[$fieldName];
            }
        } else {
            $fieldValues[$fieldName] = ($fieldInfo['is_array'] ?? false) ? [] : '';
        }
    }
}

$hasCookies = !empty(array_filter($_COOKIE, function($key) use ($fields) {
    return isset($fields[$key]) && $key !== 'form_errors';
}, ARRAY_FILTER_USE_KEY));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
  <meta http-equiv="Pragma" content="no-cache">
  <meta http-equiv="Expires" content="0">
  <title>OMODA — Инновационные автомобили нового поколения</title>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    /* ========== ВСЕ СТИЛИ (как в предыдущей версии) ========== */
    :root {
      --primary: #00A896;
      --primary-dark: #028090;
      --secondary: #05668D;
      --accent: #02C39A;
      --dark: #0A0F1C;
      --gray: #1E293B;
      --light: #F1FAEE;
      --white: #ffffff;
      --transition: all 0.4s ease;
      --danger: #e74c3c;
      --success: #2ecc71;
    }
    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
    body {
      font-family: 'Montserrat', sans-serif;
      background: var(--dark);
      color: var(--light);
      line-height:1.6;
      overflow-x:hidden;
    }
    .container {
      width: 100%;
      max-width: 1400px;
      margin: 0 auto;
      padding: 0 16px;
    }

    /* ========== ШАПКА ========== */
    header {
      position: fixed;
      top: 0; left: 0; right: 0;
      background: rgba(10, 15, 28, 0.95);
      backdrop-filter: blur(12px);
      z-index: 1000;
      height: 70px;
      border-bottom: 2px solid var(--primary);
    }
    nav {
      display: flex;
      justify-content: space-between;
      align-items: center;
      height: 100%;
    }
    .logo {
      font-size: 32px;
      font-weight: 900;
      color: var(--white);
      letter-spacing: 1px;
      background: linear-gradient(90deg, var(--primary), var(--accent));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }
    .nav-links { display: none; }
    .burger {
      cursor: pointer;
      width: 28px;
      height: 20px;
      position: relative;
    }
    .burger span {
      background: var(--light);
      height: 3px;
      width: 100%;
      position: absolute;
      left: 0;
      border-radius: 2px;
      transition: all 0.3s;
    }
    .burger span:nth-child(1) { top: 0; }
    .burger span:nth-child(2) { top: 8px; }
    .burger span:nth-child(3) { bottom: 0; }
    .burger.active span:nth-child(1) { transform: rotate(45deg); top: 8px; }
    .burger.active span:nth-child(2) { opacity: 0; }
    .burger.active span:nth-child(3) { transform: rotate(-45deg); bottom: 8px; }

    .mobile-menu {
      position: fixed;
      top: 70px;
      left: -100%;
      width: 100%;
      height: calc(100vh - 70px);
      background: var(--dark);
      transition: left 0.4s ease;
      z-index: 999;
      padding: 30px 0;
      overflow-y: auto;
    }
    .mobile-menu.active { left: 0; }
    .mobile-menu a {
      display: block;
      padding: 18px 24px;
      color: var(--light);
      font-size: 18px;
      font-weight: 600;
      text-decoration: none;
    }
    .mobile-menu a:hover { color: var(--primary); background: rgba(0, 168, 150, 0.15); }

    /* ========== HERO ========== */
    .hero {
      position: relative;
      min-height: 100vh;
      display: flex;
      align-items: center;
      padding-top: 70px;
      overflow: hidden;
      background: linear-gradient(135deg, var(--dark) 0%, var(--secondary) 100%);
    }
    .hero-content {
      position: relative;
      z-index: 3;
      text-align: center;
      padding: 0 16px;
    }
    .hero h1 {
      font-size: 38px;
      font-weight: 900;
      margin-bottom: 16px;
      line-height: 1.1;
      background: linear-gradient(90deg, var(--primary), var(--accent));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }
    .hero p {
      font-size: 18px;
      margin-bottom: 32px;
      opacity: 0.9;
      max-width: 700px;
      margin-left: auto;
      margin-right: auto;
    }
    .btn {
      background: linear-gradient(90deg, var(--primary), var(--accent));
      color: var(--white);
      padding: 16px 36px;
      border-radius: 8px;
      font-weight: 700;
      font-size: 17px;
      border: none;
      cursor: pointer;
      transition: var(--transition);
      box-shadow: 0 8px 25px rgba(0, 168, 150, 0.4);
      text-decoration: none;
      display: inline-block;
    }
    .btn:hover {
      transform: translateY(-4px);
      box-shadow: 0 15px 35px rgba(0, 168, 150, 0.6);
    }

    .stats {
      display: grid;
      grid-template-columns: 1fr;
      gap: 16px;
      margin-top: 50px;
    }
    .stat {
      padding: 24px;
      background: rgba(255,255,255,0.08);
      border-radius: 16px;
      text-align: center;
      backdrop-filter: blur(10px);
      border: 1px solid rgba(255,255,255,0.1);
    }
    .stat h3 {
      font-size: 48px;
      font-weight: 900;
      background: linear-gradient(90deg, var(--primary), var(--accent));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }

    section:not(.hero) { padding: 80px 0; }
    h2 {
      font-size: 36px;
      font-weight: 900;
      text-align: center;
      margin-bottom: 50px;
      background: linear-gradient(90deg, var(--primary), var(--accent));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }

    /* ========== МОДЕЛИ ========== */
    .models-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 24px;
    }
    .model-card {
      background: rgba(255,255,255,0.05);
      border-radius: 16px;
      overflow: hidden;
      border: 1px solid rgba(255,255,255,0.1);
      transition: var(--transition);
    }
    .model-card:hover {
      transform: translateY(-8px);
      border-color: var(--primary);
      box-shadow: 0 15px 30px rgba(0, 168, 150, 0.2);
    }
    .model-card img {
      width: 100%;
      height: 200px;
      object-fit: cover;
    }
    .model-info {
      padding: 24px;
      text-align: center;
    }
    .model-info h3 {
      font-size: 22px;
      font-weight: 700;
      color: var(--primary);
      margin-bottom: 12px;
    }

    .detail-wrapper { position: relative; display: inline-block; }
    .detail-btn {
      background: transparent;
      color: var(--accent);
      padding: 12px 28px;
      border-radius: 50px;
      font-weight: 700;
      font-size: 15px;
      border: 2px solid var(--primary);
      cursor: pointer;
      margin-top: 16px;
      transition: var(--transition);
    }
    .detail-btn:hover {
      background: var(--primary);
      color: var(--dark);
    }
    .tooltip {
      position: absolute;
      bottom: 100%;
      left: 50%;
      transform: translateX(-50%) translateY(-15px);
      background: rgba(17,17,17,0.98);
      backdrop-filter: blur(20px);
      border: 2px solid var(--primary);
      border-radius: 18px;
      padding: 20px;
      width: 340px;
      opacity: 0;
      visibility: hidden;
      transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
      pointer-events: none;
      z-index: 10;
      box-shadow: 0 20px 50px rgba(0, 168, 150, 0.4);
      margin-bottom: 20px;
    }
    .tooltip::after {
      content: '';
      position: absolute;
      top: 100%;
      left: 50%;
      transform: translateX(-50%);
      border: 12px solid transparent;
      border-top-color: var(--primary);
    }
    .detail-wrapper:hover .tooltip {
      opacity: 1;
      visibility: visible;
      transform: translateX(-50%) translateY(-10px);
    }
    .tooltip h4 { font-size: 20px; font-weight: 900; color: var(--primary); text-align: center; margin-bottom: 15px; }
    .tooltip ul { list-style: none; font-size: 14px; line-height: 1.8; color: #ddd; }
    .tooltip ul strong { color: var(--light); }

    /* ========== АНКЕТА ========== */
    .form-section {
      background: var(--gray);
      padding: 80px 0;
    }
    .form-section .container {
      max-width: 800px;
    }
    .form-card {
      background: rgba(255,255,255,0.05);
      border-radius: 20px;
      padding: 40px 30px;
      backdrop-filter: blur(10px);
      border: 1px solid rgba(255,255,255,0.1);
    }
    .form-group {
      margin-bottom: 24px;
    }
    .form-group label {
      display: block;
      font-weight: 600;
      margin-bottom: 8px;
      color: #ccc;
    }
    .form-group .required:after {
      content: " *";
      color: var(--primary);
    }
    .form-group input,
    .form-group select,
    .form-group textarea {
      width: 100%;
      padding: 14px 16px;
      background: rgba(255,255,255,0.08);
      border: 2px solid rgba(255,255,255,0.15);
      border-radius: 10px;
      font-size: 16px;
      color: var(--light);
      font-family: inherit;
      transition: all 0.3s;
    }
    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 4px rgba(0, 168, 150, 0.15);
    }
    .form-group input.error,
    .form-group select.error,
    .form-group textarea.error {
      border-color: var(--danger);
      background: rgba(231, 76, 60, 0.1);
    }
    .form-group select {
      appearance: none;
      cursor: pointer;
    }
    .form-group select option {
      background: var(--dark);
      color: var(--light);
    }
    .form-group select[multiple] {
      height: 130px;
      padding: 10px;
    }
    .form-group select[multiple] option {
      padding: 8px 12px;
      border-radius: 4px;
    }
    .form-group select[multiple] option:checked {
      background: var(--primary);
      color: white;
    }
    .radio-group {
      display: flex;
      gap: 30px;
      margin-top: 8px;
    }
    .radio-group label {
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: normal;
      color: #ccc;
      cursor: pointer;
    }
    .radio-group input[type="radio"] {
      width: 18px;
      height: 18px;
      accent-color: var(--primary);
      cursor: pointer;
    }
    .checkbox-group {
      display: flex;
      align-items: flex-start;
      gap: 12px;
      margin-top: 10px;
    }
    .checkbox-group input[type="checkbox"] {
      width: 20px;
      height: 20px;
      margin-top: 2px;
      accent-color: var(--primary);
      cursor: pointer;
      flex-shrink: 0;
    }
    .checkbox-group label {
      font-weight: normal;
      color: #aaa;
      font-size: 15px;
      line-height: 1.5;
      cursor: pointer;
    }
    .checkbox-group label a {
      color: var(--primary);
      text-decoration: none;
    }
    .checkbox-group label a:hover {
      text-decoration: underline;
    }
    .form-group small {
      display: block;
      margin-top: 6px;
      color: #888;
      font-size: 13px;
    }
    .error-message {
      color: var(--danger);
      font-size: 13px;
      margin-top: 6px;
      display: none;
    }
    .error-message.visible {
      display: block;
    }
    .global-errors {
      background: rgba(231, 76, 60, 0.15);
      border-left: 4px solid var(--danger);
      padding: 16px 20px;
      border-radius: 10px;
      margin-bottom: 24px;
      color: #f66;
    }
    .global-errors ul {
      margin-top: 8px;
      margin-left: 20px;
      list-style: none;
    }
    .global-errors ul li {
      padding: 4px 0;
    }
    .global-errors ul li strong {
      color: var(--light);
    }
    .alert {
      padding: 16px 20px;
      border-radius: 10px;
      margin-bottom: 24px;
      font-weight: 600;
    }
    .alert-success {
      background: rgba(46, 204, 113, 0.15);
      color: var(--success);
      border: 1px solid rgba(46, 204, 113, 0.3);
    }
    .alert-error {
      background: rgba(231, 76, 60, 0.15);
      color: var(--danger);
      border: 1px solid rgba(231, 76, 60, 0.3);
    }
    .alert-success a {
      color: var(--success);
      font-weight: 700;
    }
    .submit-btn {
      width: 100%;
      padding: 16px;
      background: linear-gradient(90deg, var(--primary), var(--accent));
      color: white;
      border: none;
      border-radius: 10px;
      font-size: 18px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.3s;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .submit-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(0, 168, 150, 0.4);
    }
    .submit-btn:disabled {
      opacity: 0.6;
      cursor: not-allowed;
      transform: none;
    }
    .credentials-box {
      background: rgba(255, 193, 7, 0.15);
      border: 1px solid rgba(255, 193, 7, 0.3);
      padding: 16px 20px;
      border-radius: 10px;
      margin: 16px 0;
    }
    .credentials-box strong {
      color: #ffc107;
    }
    .btn-link {
      display: inline-block;
      padding: 12px 24px;
      border-radius: 8px;
      text-decoration: none;
      font-weight: 600;
      font-size: 15px;
      transition: all 0.3s;
      text-align: center;
    }
    .btn-link-primary {
      background: var(--primary);
      color: white;
    }
    .btn-link-primary:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
    }
    .btn-link-admin {
      background: var(--danger);
      color: white;
    }
    .btn-link-admin:hover {
      background: #c0392b;
      transform: translateY(-2px);
    }
    .buttons-bar {
      display: flex;
      justify-content: center;
      gap: 15px;
      margin-top: 30px;
      flex-wrap: wrap;
    }
    .auth-status {
      margin-bottom: 20px;
      padding: 12px 16px;
      background: rgba(255,255,255,0.05);
      border-radius: 8px;
    }
    .auth-status a {
      color: var(--primary);
      text-decoration: none;
    }
    .auth-status a:hover {
      text-decoration: underline;
    }
    .login-form {
      background: rgba(255,255,255,0.05);
      padding: 20px;
      border-radius: 10px;
      margin-bottom: 20px;
      display: none;
    }
    .login-form input {
      padding: 12px;
      background: rgba(255,255,255,0.1);
      border: 1px solid rgba(255,255,255,0.2);
      border-radius: 8px;
      color: var(--light);
      font-size: 15px;
    }
    .login-form button {
      padding: 12px 30px;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
    }
    .login-form button:hover {
      background: var(--primary-dark);
    }

    /* ========== ФУТЕР ========== */
    footer {
      background: var(--gray);
      padding: 80px 0 40px;
      border-top: 2px solid var(--primary);
      margin-top: 0;
    }
    footer .container > div {
      display: grid;
      grid-template-columns: 1fr;
      gap: 40px;
      text-align: center;
    }
    footer h3, footer h4 {
      font-size: 24px;
      background: linear-gradient(90deg, var(--primary), var(--accent));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      margin-bottom: 20px;
    }
    footer a {
      color: var(--primary);
      text-decoration: none;
    }
    footer a:hover {
      text-decoration: underline;
    }

    /* ========== АДАПТИВНОСТЬ ========== */
    @media (min-width: 768px) {
      .hero h1 { font-size: 52px; }
      .hero p { font-size: 22px; }
      .stats { grid-template-columns: repeat(2, 1fr); }
      .models-grid { grid-template-columns: repeat(2, 1fr); }
      h2 { font-size: 42px; }
      section:not(.hero) { padding: 100px 0; }
      .form-section .container { max-width: 700px; }
    }

    @media (min-width: 992px) {
      .nav-links {
        display: flex;
        gap: 40px;
        align-items: center;
      }
      .nav-links a {
        color: var(--light);
        font-weight: 600;
        font-size: 16px;
        position: relative;
        text-decoration: none;
      }
      .nav-links a::after {
        content: ''; position: absolute; bottom: -8px; left: 0; width: 0; height: 2px;
        background: var(--primary); transition: var(--transition);
      }
      .nav-links a:hover::after { width: 100%; }
      .burger { display: none; }

      .hero h1 { font-size: 64px; }
      .hero p { font-size: 24px; }
      .stats { grid-template-columns: repeat(3, 1fr); gap: 30px; }
      .stat h3 { font-size: 56px; }
      .models-grid { grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; }
      .model-card img { height: 220px; }

      footer .container > div {
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        text-align: left;
      }
      footer .container > div > div:last-child { text-align: right; }
      .form-section .container { max-width: 800px; }
      .form-card { padding: 50px 40px; }
    }

    @media (min-width: 1200px) {
      .container { padding: 0 40px; }
    }

    @media (max-width: 480px) {
      .form-card { padding: 24px 16px; }
      .radio-group { flex-direction: column; gap: 10px; }
      .buttons-bar { flex-direction: column; align-items: center; }
      .buttons-bar .btn-link { width: 100%; }
      .login-form input { width: 100%; margin-bottom: 10px; }
    }
  </style>
</head>
<body>

  <!-- ========== ШАПКА ========== -->
  <header>
    <nav class="container">
      <div class="logo">OMODA</div>
      <ul class="nav-links">
        <li><a href="#models">Модели</a></li>
        <li><a href="#advantages">Технологии</a></li>
        <li><a href="#anketa">Анкета</a></li>
        <li><a href="admin_login.php">Админ</a></li>
      </ul>
      <a href="#anketa" class="btn">Заполнить анкету</a>
      <div class="burger" id="burger">
        <span></span><span></span><span></span>
      </div>
    </nav>
    <ul class="mobile-menu" id="mobileMenu">
      <li><a href="#models">Модели</a></li>
      <li><a href="#advantages">Технологии</a></li>
      <li><a href="#anketa">Анкета</a></li>
      <li><a href="admin_login.php">Админ</a></li>
    </ul>
  </header>

  <!-- ========== HERO ========== -->
  <section class="hero">
    <div class="container">
      <div class="hero-content">
        <h1>OMODA — Будущее в движении</h1>
        <p>Инновационные автомобили с экологичными технологиями и современным дизайном для нового поколения водителей</p>
        <a href="#anketa" class="btn">Узнать больше</a>
        <div class="stats">
          <div class="stat"><h3>Eco+</h3><p>Экологичные решения</p></div>
          <div class="stat"><h3>AI</h3><p>Искусственный интеллект</p></div>
          <div class="stat"><h3>5G</h3><p>Современные технологии</p></div>
          <div class="stat"><h3>EV</h3><p>Электрические модели</p></div>
          <div class="stat"><h3>∞</h3><p>Безграничные возможности</p></div>
          <div class="stat"><h3>2026</h3><p>Новое поколение</p></div>
        </div>
      </div>
    </div>
  </section>

  <!-- ========== МОДЕЛИ ========== -->
  <section id="models">
    <div class="container">
      <h2>Модельный ряд OMODA</h2>
      <div class="models-grid">
        <div class="model-card">
          <img src="S5.jpg" alt="OMODA S5">
          <div class="model-info">
            <h3>OMODA S5</h3>
            <p>Электрический кроссовер нового поколения</p>
            <div class="detail-wrapper">
              <button class="detail-btn">Подробнее</button>
              <div class="tooltip">
                <h4>OMODA S5 Electric</h4>
                <ul>
                  <li><strong>Тип двигателя:</strong> Электрический</li>
                  <li><strong>Мощность:</strong> 204 л.с.</li>
                  <li><strong>0-100 км/ч:</strong> 7.8 сек</li>
                  <li><strong>Запас хода:</strong> 450 км</li>
                  <li><strong>Цена от:</strong> 3 200 000 ₽</li>
                </ul>
              </div>
            </div>
          </div>
        </div>
        <div class="model-card">
          <img src="C7.jpg" alt="OMODA C7">
          <div class="model-info">
            <h3>OMODA C7</h3>
            <p>Спортивный седан премиум-класса</p>
            <div class="detail-wrapper">
              <button class="detail-btn">Подробнее</button>
              <div class="tooltip">
                <h4>OMODA C7 Turbo Fam</h4>
                <ul>
                  <li><strong>Двигатель:</strong> 2.0L Turbo</li>
                  <li><strong>Мощность:</strong> 250 л.с.</li>
                  <li><strong>0-100 км/ч:</strong> 6.2 сек</li>
                  <li><strong>Привод:</strong> Полный</li>
                  <li><strong>Цена от:</strong> 4 500 000 ₽</li>
                </ul>
              </div>
            </div>
          </div>
        </div>
        <div class="model-card">
          <img src="S5GT.jpg" alt="OMODA S5 GT">
          <div class="model-info">
            <h3>OMODA S5 GT</h3>
            <p>Седан с гибридной установкой</p>
            <div class="detail-wrapper">
              <button class="detail-btn">Подробнее</button>
              <div class="tooltip">
                <h4>OMODA S5 GT</h4>
                <ul>
                  <li><strong>Двигатель:</strong> 1.5L Hybrid</li>
                  <li><strong>Мощность:</strong> 190 л.с.</li>
                  <li><strong>Расход топлива:</strong> 5.2 л/100км</li>
                  <li><strong>Багажник:</strong> 580–1650 л</li>
                  <li><strong>Цена от:</strong> 3 800 000 ₽</li>
                </ul>
              </div>
            </div>
          </div>
        </div>
        <div class="model-card">
          <img src="C5.jpg" alt="OMODA C5">
          <div class="model-info">
            <h3>OMODA C5</h3>
            <p>Компактный городской электромобиль</p>
            <div class="detail-wrapper">
              <button class="detail-btn">Подробнее</button>
              <div class="tooltip">
                <h4>OMODA C3 Electric</h4>
                <ul>
                  <li><strong>Мощность:</strong> 136 л.с.</li>
                  <li><strong>0-100 км/ч:</strong> 9.1 сек</li>
                  <li><strong>Запас хода:</strong> 320 км</li>
                  <li><strong>Быстрая зарядка:</strong> 30 мин (0-80%)</li>
                  <li><strong>Цена от:</strong> 2 400 000 ₽</li>
                </ul>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ========== ТЕХНОЛОГИИ ========== -->
  <section id="advantages" style="background:var(--gray);">
    <div class="container">
      <h2>Технологии OMODA</h2>
      <div class="models-grid">
        <div class="model-card">
          <div class="model-info" style="padding:40px;">
            <h3>Экологичность</h3>
            <p>Электрические и гибридные силовые установки с нулевым уровнем выбросов</p>
          </div>
        </div>
        <div class="model-card">
          <div class="model-info" style="padding:40px;">
            <h3>Автопилот</h3>
            <p>Система автономного вождения уровня 2+ для безопасного движения</p>
          </div>
        </div>
        <div class="model-card">
          <div class="model-info" style="padding:40px;">
            <h3>Интеллект</h3>
            <p>Искусственный интеллект для персонализации опыта вождения</p>
          </div>
        </div>
        <div class="model-card">
          <div class="model-info" style="padding:40px;">
            <h3>Дизайн</h3>
            <p>Минималистичный футуристичный дизайн с акцентом на аэродинамику</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ========== АНКЕТА ========== -->
  <section id="anketa" class="form-section">
    <div class="container">
      <h2>📝 Анкета разработчика OMODA</h2>
      <div class="form-card">

        <?php if ($hasCookies && empty($showErrors) && empty($_POST)): ?>
          <div class="alert alert-success">
            ✨ Ваши данные подставлены из Cookies (действительны 1 год).
          </div>
        <?php endif; ?>

        <?php if ($successMessage): ?>
          <div class="alert alert-success">
            <?= htmlspecialchars($successMessage) ?>
            <?php if ($generatedCredentials): ?>
              <div class="credentials-box">
                <strong>🔑 Логин:</strong> <?= htmlspecialchars($generatedCredentials['login']) ?><br>
                <strong>🔒 Пароль:</strong> <?= htmlspecialchars($generatedCredentials['password']) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($showErrors)): ?>
          <div class="global-errors">
            <strong>⚠️ Исправьте ошибки:</strong>
            <ul>
              <?php foreach ($showErrors as $field => $message): ?>
                <li><strong><?= htmlspecialchars($fields[$field]['label'] ?? $field) ?>:</strong> <?= htmlspecialchars($message) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <!-- Статус авторизации -->
        <div class="auth-status">
          <?php if ($isAuthorized && $currentApplication): ?>
            <p>👤 Вы авторизованы как <strong><?= htmlspecialchars($currentApplication['login'] ?? '') ?></strong>
            <a href="?logout_user=1" style="float:right; color: var(--danger);">Выйти</a></p>
          <?php else: ?>
            <p>🔒 Вы не авторизованы.
            <a href="#" onclick="document.getElementById('loginForm').style.display='block'; return false;">Войти</a></p>
          <?php endif; ?>
        </div>

        <!-- Форма входа -->
        <div id="loginForm" class="login-form">
          <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="login_action" value="1">
            <div style="display: flex; gap: 15px; flex-wrap: wrap; align-items: center;">
              <input type="text" name="login" placeholder="Логин" required style="flex:1; min-width:150px;">
              <input type="password" name="password" placeholder="Пароль" required style="flex:1; min-width:150px;">
              <button type="submit">Войти</button>
            </div>
            <?php if (isset($loginError)): ?>
              <div style="color: var(--danger); margin-top: 10px;"><?= htmlspecialchars($loginError) ?></div>
            <?php endif; ?>
          </form>
        </div>

        <!-- Форма анкеты -->
        <form method="POST" action="">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

          <?php foreach ($fields as $fieldName => $fieldInfo): ?>
            <div class="form-group">
              <label class="<?= $fieldInfo['required'] ? 'required' : '' ?>"><?= htmlspecialchars($fieldInfo['label']) ?></label>

              <?php if (($fieldInfo['type'] ?? '') === 'radio'): ?>
                <div class="radio-group">
                  <label><input type="radio" name="<?= htmlspecialchars($fieldName) ?>" value="male" <?= ($fieldValues[$fieldName] ?? '') == 'male' ? 'checked' : '' ?>> Мужской</label>
                  <label><input type="radio" name="<?= htmlspecialchars($fieldName) ?>" value="female" <?= ($fieldValues[$fieldName] ?? '') == 'female' ? 'checked' : '' ?>> Женский</label>
                </div>

              <?php elseif (($fieldInfo['type'] ?? '') === 'checkbox'): ?>
                <div class="checkbox-group">
                  <input type="checkbox" name="<?= htmlspecialchars($fieldName) ?>" value="1" <?= ($fieldValues[$fieldName] ?? 0) == 1 ? 'checked' : '' ?>>
                  <label><?= htmlspecialchars($fieldInfo['label']) ?></label>
                </div>

              <?php elseif (($fieldInfo['type'] ?? '') === 'textarea'): ?>
                <textarea name="<?= htmlspecialchars($fieldName) ?>" rows="5" placeholder="<?= htmlspecialchars($fieldInfo['placeholder'] ?? '') ?>" class="<?= in_array($fieldName, $showErrorFields) ? 'error' : '' ?>"><?= htmlspecialchars($fieldValues[$fieldName] ?? '') ?></textarea>

              <?php elseif ($fieldInfo['is_array'] ?? false): ?>
                <select name="<?= htmlspecialchars($fieldName) ?>[]" multiple class="<?= in_array($fieldName, $showErrorFields) ? 'error' : '' ?>">
                  <?php foreach ($fieldInfo['options'] as $option): ?>
                    <?php $selected = in_array($option, $fieldValues[$fieldName] ?? []) ? 'selected' : ''; ?>
                    <option value="<?= htmlspecialchars($option) ?>" <?= $selected ?>><?= htmlspecialchars($option) ?></option>
                  <?php endforeach; ?>
                </select>
                <small>Ctrl + клик для выбора нескольких</small>

              <?php else: ?>
                <input type="<?= ($fieldName === 'birth_date' ? 'date' : ($fieldName === 'email' ? 'email' : ($fieldName === 'phone' ? 'tel' : 'text'))) ?>"
                       name="<?= htmlspecialchars($fieldName) ?>"
                       value="<?= htmlspecialchars($fieldValues[$fieldName] ?? '') ?>"
                       placeholder="<?= htmlspecialchars($fieldInfo['placeholder'] ?? '') ?>"
                       class="<?= in_array($fieldName, $showErrorFields) ? 'error' : '' ?>">
              <?php endif; ?>

              <?php if (isset($showErrors[$fieldName])): ?>
                <div class="error-message visible"><?= htmlspecialchars($showErrors[$fieldName]) ?></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>

          <button type="submit" class="submit-btn"><?= $isAuthorized ? '✏️ Обновить анкету' : '✉️ Отправить заявку' ?></button>
        </form>

        <div class="buttons-bar">
          <a href="view.php" class="btn-link btn-link-primary">📊 Посмотреть все анкеты</a>
          <a href="admin_login.php" class="btn-link btn-link-admin">👑 Админ-панель</a>
        </div>

      </div>
    </div>
  </section>

  <!-- ========== ФУТЕР ========== -->
  <footer>
    <div class="container">
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(250px,1fr)); gap:50px; margin-bottom:60px;">
        <div>
          <h3 style="font-size:28px; font-weight:900; margin-bottom:20px;">OMODA РОССИЯ</h3>
          <p style="color:#aaa; line-height:1.8;">
            Официальный дилер OMODA в России<br>
            Проект ООО «ЕЗИДСИЙ АВТОПРОМ»<br>
            ИНН 777777777 / ОГРН 1232393323
          </p>
        </div>
        <div>
          <h4 style="font-size:20px; font-weight:700; color:var(--light); margin-bottom:15px;">Контакты</h4>
          <p style="color:#aaa; line-height:1.9;">
            <strong>Адрес:</strong> Краснодар, РОССИЯ <br>
            <strong>Телефон:</strong> <a href="tel:+79183947929" style="color:var(--primary); text-decoration:none;">+ 7 ( 918 ) 394 - 79 - 29</a><br>
            <strong>Режим работы:</strong> Пн–Вс: 09:00–21:00<br>
            <strong>E-mail:</strong> martin.aslanov000@mail.ru
          </p>
        </div>
        <div>
          <h4 style="font-size:20px; font-weight:700; color:var(--light); margin-bottom:15px;">Навигация</h4>
          <ul style="list-style:none; color:#aaa; line-height:2.2;">
            <li><a href="#models" style="color:#aaa; text-decoration:none;">Модели</a></li>
            <li><a href="#advantages" style="color:#aaa; text-decoration:none;">Технологии</a></li>
            <li><a href="#anketa" style="color:var(--primary); text-decoration:none;">Анкета</a></li>
            <li><a href="admin_login.php" style="color:var(--primary); text-decoration:none;">Админ-панель</a></li>
          </ul>
        </div>
        <div style="text-align:right;">
          <div style="margin-bottom:30px;">
            <div class="logo" style="font-size:48px; display:inline-block;">OMODA</div>
          </div>
          <p style="color:#666; font-size:14px;">
            © 2025 OMODA Россия<br>
            Будущее в движении. Технологии завтрашнего дня.
          </p>
        </div>
      </div>
      <div style="text-align:center; padding-top:40px; border-top:1px solid rgba(255,255,255,0.1); color:#666; font-size:13px;">
        <p>
          Проект ООО «Езидский АВТОПРОМ», Krasnodar, Россия<br>
          OMODA и логотип являются зарегистрированными товарными знаками OMODA Auto Group
        </p>
      </div>
    </div>
  </footer>

  <!-- ========== СКРИПТЫ ========== -->
  <script>
    // Бургер-меню
    document.getElementById('burger').addEventListener('click', function() {
      this.classList.toggle('active');
      document.getElementById('mobileMenu').classList.toggle('active');
    });

    // Закрытие меню при клике на ссылку
    document.querySelectorAll('.mobile-menu a').forEach(function(link) {
      link.addEventListener('click', function() {
        document.getElementById('burger').classList.remove('active');
        document.getElementById('mobileMenu').classList.remove('active');
      });
    });

    // Плавная прокрутка для якорных ссылок
    document.querySelectorAll('a[href^="#"]').forEach(function(anchor) {
      anchor.addEventListener('click', function(e) {
        const targetId = this.getAttribute('href');
        if (targetId === '#') return;
        const target = document.querySelector(targetId);
        if (target) {
          e.preventDefault();
          const headerHeight = 70;
          const targetPosition = target.getBoundingClientRect().top + window.pageYOffset - headerHeight;
          window.scrollTo({ top: targetPosition, behavior: 'smooth' });
        }
      });
    });
  </script>

</body>
</html>