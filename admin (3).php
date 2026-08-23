<?php
// ========== ОТКЛЮЧАЕМ КЭШИРОВАНИЕ ==========
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

session_start();
require_once 'db.php';

// Проверка авторизации админа
if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit;
}

// Выход из админки
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php?logout_success=1');
    exit;
}

// ========== УДАЛЕНИЕ С CSRF ЗАЩИТОЙ ==========
if (isset($_GET['delete']) && isset($_GET['csrf_token'])) {
    if (verifyCsrfToken($_GET['csrf_token'])) {
        $id = (int)$_GET['delete'];
        if ($id > 0) {
            deleteApplication($id);
            header('Location: admin.php?deleted=1');
            exit;
        }
    } else {
        // При ошибке CSRF просто редиректим без ошибки
        header('Location: admin.php');
        exit;
    }
}

$applications = getAllApplications();
$stats = getmodelstats();
$admin = getAdminById($_SESSION['admin_id']);
$csrf_token = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>Панель администратора</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }
        .container { max-width: 1400px; margin: 0 auto; }
        .header {
            background: white;
            border-radius: 12px;
            padding: 20px 30px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .header h1 { color: #333; }
        .header .logout-btn {
            background: #dc3545;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: background 0.3s;
        }
        .header .logout-btn:hover { background: #c82333; }
        .header .back-link {
            color: #667eea;
            text-decoration: none;
            margin-right: 15px;
        }
        .card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .table-wrapper { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
        }
        th { 
            background: #f8f9fa; 
            color: #333; 
            font-weight: 700;
            position: sticky;
            top: 0;
        }
        tr:hover { background: #f1f5f9; }
        .btn {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            border: none;
            cursor: pointer;
        }
        .btn-delete { background: #ef4444; color: white; }
        .btn-delete:hover { background: #dc2626; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
        }
        .stat-item {
            background: #f8fafc;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            border: 1px solid #e2e8f0;
        }
        .stat-item .lang { font-weight: bold; color: #1e293b; }
        .stat-item .count { font-size: 1.5rem; color: #3b82f6; }
        .success { background: #d4edda; padding: 10px; border-radius: 8px; margin-bottom: 20px; color: #155724; }
        .error-msg { background: #f8d7da; padding: 10px; border-radius: 8px; margin-bottom: 20px; color: #721c24; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .login-badge {
            background: #fff3cd;
            color: #856404;
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 700;
            font-family: 'Courier New', monospace;
            display: inline-block;
        }
        .password-badge {
            background: #e8f0fe;
            color: #1a3a6b;
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 700;
            font-family: 'Courier New', monospace;
            display: inline-block;
        }
        .copy-btn {
            background: #667eea;
            color: white;
            border: none;
            padding: 3px 12px;
            border-radius: 6px;
            font-size: 11px;
            cursor: pointer;
            transition: all 0.2s;
            margin-left: 6px;
            font-weight: 600;
        }
        .copy-btn:hover { background: #4a5fc1; transform: scale(1.05); }
        .copy-btn.copied { background: #28a745; }
        .edit-hint {
            background: #fff3cd;
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            border-left: 4px solid #ffc107;
            font-size: 14px;
            color: #856404;
        }
        .edit-hint a {
            color: #667eea;
            font-weight: 600;
            text-decoration: none;
        }
        .edit-hint a:hover { text-decoration: underline; }
        @media (max-width: 768px) {
            th, td { padding: 8px 10px; font-size: 12px; }
            .login-badge, .password-badge { font-size: 11px; padding: 3px 10px; }
            .header { flex-direction: column; gap: 15px; text-align: center; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1>👑 Панель администратора</h1>
            <p style="color: #666; margin-top: 5px;">
                Добро пожаловать, <strong><?= htmlspecialchars($admin['login'] ?? 'admin', ENT_QUOTES, 'UTF-8') ?></strong>
            </p>
        </div>
        <div>
            <a href="index.php" class="back-link">← На главную</a>
            <a href="?logout=1" class="logout-btn">🚪 Выйти</a>
        </div>
    </div>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="success">✅ Анкета успешно удалена.</div>
    <?php endif; ?>

    <!-- Статистика -->
    <div class="card">
        <h2>📊 Статистика по языкам программирования</h2>
        <div class="stats-grid">
            <?php foreach ($stats as $stat): ?>
                <div class="stat-item">
                    <div class="lang"><?= htmlspecialchars($stat['name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="count"><?= (int)$stat['cnt'] ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Список анкет -->
    <div class="card">
        <h2>📋 Все анкеты</h2>
        
        <div class="edit-hint">
            💡 <strong>Как пользователь может отредактировать свои данные:</strong>
            Скопируйте логин и пароль из таблицы ниже, перейдите на 
            <a href="index.php" target="_blank">главную страницу анкеты</a> и войдите под ними.
        </div>

        <?php if (empty($applications)): ?>
            <p>Нет анкет.</p>
        <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>ФИО</th>
                            <th>🔑 Логин</th>
                            <th>🔒 Пароль</th>
                            <th>Телефон</th>
                            <th>Email</th>
                            <th>Модели</th>
                            <th>Дата</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($applications as $app): ?>
                            <tr>
                                <td><?= (int)$app['id'] ?></td>
                                <td><strong><?= htmlspecialchars($app['full_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td>
                                    <span class="login-badge" id="login_<?= $app['id'] ?>">
                                        <?= htmlspecialchars($app['login'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <?php if (!empty($app['login'])): ?>
                                        <button class="copy-btn" onclick="copyToClipboard('login_<?= $app['id'] ?>', this)">📋</button>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="password-badge" id="password_<?= $app['id'] ?>">
                                        <?= htmlspecialchars($app['password'] ?? '••••••••', ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <?php if (!empty($app['password'])): ?>
                                        <button class="copy-btn" onclick="copyToClipboard('password_<?= $app['id'] ?>', this)">📋</button>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($app['phone'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($app['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($app['models'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= date('d.m.Y', strtotime($app['created_at'])) ?></td>
                                <td class="actions">
                                    <a href="admin.php?delete=<?= (int)$app['id'] ?>&csrf_token=<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>"
                                       class="btn btn-delete"
                                       onclick="return confirm('Удалить анкету?')">🗑️ Удалить</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function copyToClipboard(elementId, button) {
    const element = document.getElementById(elementId);
    const text = element.textContent.trim();
    
    if (!text || text === '—' || text === '••••••••') {
        alert('Нечего копировать!');
        return;
    }
    
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => {
            button.textContent = '✅';
            button.classList.add('copied');
            setTimeout(() => {
                button.textContent = '📋';
                button.classList.remove('copied');
            }, 2000);
        }).catch(() => {
            fallbackCopy(text, button);
        });
    } else {
        fallbackCopy(text, button);
    }
}

function fallbackCopy(text, button) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
        document.execCommand('copy');
        button.textContent = '✅';
        button.classList.add('copied');
        setTimeout(() => {
            button.textContent = '📋';
            button.classList.remove('copied');
        }, 2000);
    } catch (err) {
        alert('Не удалось скопировать. Скопируйте вручную: ' + text);
    }
    document.body.removeChild(textarea);
}
</script>
</body>
</html>