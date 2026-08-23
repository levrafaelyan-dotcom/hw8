<?php
session_start();
require_once 'db.php';

// ========== ПРОВЕРКА АВТОРИЗАЦИИ АДМИНА ==========
if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die('Неверный ID.');
}

$application = getApplicationById($id);
if (!$application) {
    die('Анкета не найдена.');
}
$languages = getApplicationLanguages($id);

$allLanguages = [];
$stmt = $pdo->query("SELECT name FROM language ORDER BY name");
$allLanguages = $stmt->fetchAll(PDO::FETCH_COLUMN);

$errors = [];
$csrf_token = generateCsrfToken();

// ========== ОБРАБОТКА POST (ОБНОВЛЕНИЕ) ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ========== ЗАЩИТА ОТ CSRF ==========
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $errors['csrf'] = 'Ошибка безопасности. Попробуйте снова.';
    } else {
        $formData = [
            'full_name' => trim($_POST['full_name'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'birth_date' => $_POST['birth_date'] ?? '',
            'gender' => $_POST['gender'] ?? '',
            'programming_languages' => $_POST['programming_languages'] ?? [],
            'biography' => trim($_POST['biography'] ?? ''),
            'contract_accepted' => isset($_POST['contract_accepted']) ? 1 : 0,
        ];

        // Валидация
        if (empty($formData['full_name'])) {
            $errors['full_name'] = 'ФИО обязательно.';
        } elseif (mb_strlen($formData['full_name']) > 150) {
            $errors['full_name'] = 'ФИО не должно превышать 150 символов.';
        } elseif (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $formData['full_name'])) {
            $errors['full_name'] = 'Только буквы, пробелы и дефисы.';
        }

        if (empty($formData['phone'])) {
            $errors['phone'] = 'Телефон обязателен.';
        } elseif (!preg_match('/^[\+\d\s\-\(\)]{7,20}$/', $formData['phone'])) {
            $errors['phone'] = 'От 7 до 20 символов (цифры, +, -, пробелы, скобки).';
        }

        if (empty($formData['email'])) {
            $errors['email'] = 'Email обязателен.';
        } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Некорректный email адрес.';
        }

        if (empty($formData['birth_date'])) {
            $errors['birth_date'] = 'Дата рождения обязательна.';
        } elseif (!checkBirthDate($formData['birth_date'])) {
            $errors['birth_date'] = 'Дата рождения не может быть в будущем.';
        }

        if (empty($formData['gender'])) {
            $errors['gender'] = 'Выберите пол.';
        } elseif (!in_array($formData['gender'], ['male', 'female'])) {
            $errors['gender'] = 'Неверное значение пола.';
        }

        if (empty($formData['programming_languages'])) {
            $errors['programming_languages'] = 'Выберите хотя бы один язык.';
        } else {
            $allowed = ['Pascal', 'C', 'C++', 'JavaScript', 'PHP', 'Python', 'Java', 'Haskell', 'Clojure', 'Prolog', 'Scala', 'Go'];
            foreach ($formData['programming_languages'] as $lang) {
                if (!in_array($lang, $allowed)) {
                    $errors['programming_languages'] = 'Выбран недопустимый язык.';
                    break;
                }
            }
        }

        if (strlen($formData['biography']) > 5000) {
            $errors['biography'] = 'Не более 5000 символов.';
        }

        if (!$formData['contract_accepted']) {
            $errors['contract_accepted'] = 'Необходимо подтвердить ознакомление с контрактом.';
        }

        if (empty($errors)) {
            try {
                updateApplicationAdmin($id, $formData);
                header('Location: admin.php?updated=1');
                exit;
            } catch (Exception $e) {
                $errors['database'] = 'Ошибка обновления: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Редактирование анкеты</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 40px 20px;
        }
        .container { max-width: 800px; margin: 0 auto; }
        .card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 { color: #333; margin-bottom: 20px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; font-weight: 600; margin-bottom: 8px; color: #333; }
        .required:after { content: " *"; color: red; }
        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
        }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #667eea; }
        input.error, select.error, textarea.error {
            border-color: #dc3545;
            background-color: #fff8f8;
        }
        .radio-group { display: flex; gap: 20px; margin-top: 8px; }
        .radio-group label { display: inline-flex; align-items: center; font-weight: normal; }
        .radio-group input { width: auto; margin-right: 8px; }
        select[multiple] { height: 150px; }
        .checkbox-group { margin: 15px 0; }
        .checkbox-group label { display: inline-flex; align-items: center; font-weight: normal; }
        .checkbox-group input { margin-right: 10px; width: auto; }
        button {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }
        button:hover { transform: translateY(-2px); }
        .error-message { color: #dc3545; font-size: 0.85em; margin-top: 5px; }
        .alert-error {
            background: #f8d7da;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert-error ul { margin-left: 20px; margin-top: 8px; }
        .back-link { display: inline-block; margin-top: 20px; color: #667eea; text-decoration: none; }
        .back-link:hover { text-decoration: underline; }
        small { color: #666; font-size: 0.75em; display: block; margin-top: 5px; }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <h1>✏️ Редактирование анкеты #<?= (int)$id ?></h1>

        <?php if (!empty($errors)): ?>
            <div class="alert-error">
                <strong>⚠️ Исправьте ошибки:</strong>
                <ul>
                    <?php foreach ($errors as $field => $message): ?>
                        <li><strong><?= e($field) ?>:</strong> <?= e($message) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
            
            <div class="form-group">
                <label class="required">ФИО</label>
                <input type="text" name="full_name" 
                       value="<?= e($application['full_name']) ?>"
                       class="<?= isset($errors['full_name']) ? 'error' : '' ?>">
                <?php if (isset($errors['full_name'])): ?>
                    <div class="error-message"><?= e($errors['full_name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="required">Телефон</label>
                <input type="tel" name="phone" 
                       value="<?= e($application['phone']) ?>"
                       class="<?= isset($errors['phone']) ? 'error' : '' ?>">
                <?php if (isset($errors['phone'])): ?>
                    <div class="error-message"><?= e($errors['phone']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="required">Email</label>
                <input type="email" name="email" 
                       value="<?= e($application['email']) ?>"
                       class="<?= isset($errors['email']) ? 'error' : '' ?>">
                <?php if (isset($errors['email'])): ?>
                    <div class="error-message"><?= e($errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="required">Дата рождения</label>
                <input type="date" name="birth_date" 
                       value="<?= e($application['birth_date']) ?>"
                       class="<?= isset($errors['birth_date']) ? 'error' : '' ?>">
                <?php if (isset($errors['birth_date'])): ?>
                    <div class="error-message"><?= e($errors['birth_date']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="required">Пол</label>
                <div class="radio-group">
                    <label>
                        <input type="radio" name="gender" value="male" <?= $application['gender'] == 'male' ? 'checked' : '' ?>>
                        Мужской
                    </label>
                    <label>
                        <input type="radio" name="gender" value="female" <?= $application['gender'] == 'female' ? 'checked' : '' ?>>
                        Женский
                    </label>
                </div>
                <?php if (isset($errors['gender'])): ?>
                    <div class="error-message"><?= e($errors['gender']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="required">Языки программирования</label>
                <select name="programming_languages[]" multiple 
                        class="<?= isset($errors['programming_languages']) ? 'error' : '' ?>">
                    <?php foreach ($allLanguages as $lang): ?>
                        <?php $selected = in_array($lang, $languages) ? 'selected' : ''; ?>
                        <option value="<?= e($lang) ?>" <?= $selected ?>>
                            <?= e($lang) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small>Ctrl + клик для множественного выбора</small>
                <?php if (isset($errors['programming_languages'])): ?>
                    <div class="error-message"><?= e($errors['programming_languages']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label>Биография</label>
                <textarea name="biography" rows="5" 
                          class="<?= isset($errors['biography']) ? 'error' : '' ?>"><?= e($application['biography'] ?? '') ?></textarea>
                <?php if (isset($errors['biography'])): ?>
                    <div class="error-message"><?= e($errors['biography']) ?></div>
                <?php endif; ?>
            </div>

            <div class="checkbox-group">
                <label>
                    <input type="checkbox" name="contract_accepted" value="1" <?= $application['contract_accepted'] ? 'checked' : '' ?>>
                    Ознакомлен с контрактом
                </label>
                <?php if (isset($errors['contract_accepted'])): ?>
                    <div class="error-message"><?= e($errors['contract_accepted']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit">💾 Сохранить изменения</button>
        </form>

        <a href="admin.php" class="back-link">← Назад к списку</a>
    </div>
</div>
</body>
</html>