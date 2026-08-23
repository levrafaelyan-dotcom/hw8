<?php
// ========== ОТКЛЮЧАЕМ КЭШИРОВАНИЕ ==========
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

require_once 'db.php';

$applications = getAllApplications();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>Просмотр анкет</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }
        .container { max-width: 1200px; margin: 0 auto; }
        .header {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .header h1 { color: #333; margin-bottom: 10px; }
        .header p { color: #666; }
        .header .btn-group {
            display: flex;
            justify-content: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 15px;
        }
        .header a {
            display: inline-block;
            padding: 10px 25px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: transform 0.2s;
        }
        .header a:hover { transform: translateY(-2px); }
        .header .admin-link { background: #dc3545; }
        .card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .card:hover { transform: translateY(-3px); }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 15px;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .card-header h3 { color: #667eea; font-size: 1.3rem; }
        .id { background: #667eea; color: white; padding: 4px 16px; border-radius: 20px; font-size: 13px; font-weight: 600; }
        .info-row { display: flex; margin-bottom: 10px; flex-wrap: wrap; align-items: center; }
        .info-label { width: 140px; font-weight: 600; color: #555; flex-shrink: 0; }
        .info-value { flex: 1; color: #333; }
        .models { display: inline-block; background: #e8f0fe; padding: 4px 12px; border-radius: 12px; margin: 2px 3px; font-size: 13px; }
        .badge { display: inline-block; padding: 4px 14px; border-radius: 20px; font-size: 13px; font-weight: 600; }
        .badge-male { background: #d4edda; color: #155724; }
        .badge-female { background: #f8d7da; color: #721c24; }
        .badge-contract { background: #d1ecf1; color: #0c5460; }
        .empty { text-align: center; padding: 40px; color: #888; }
        .edit-hint {
            margin-top: 15px;
            padding: 15px 20px;
            background: #f8f9fa;
            border-radius: 10px;
            border-left: 4px solid #667eea;
            font-size: 14px;
            color: #555;
        }
        .edit-hint a {
            color: #667eea;
            font-weight: 600;
            text-decoration: none;
        }
        .edit-hint a:hover { text-decoration: underline; }
        @media (max-width: 768px) {
            .info-label { width: 100%; margin-bottom: 3px; }
            .card-header h3 { font-size: 1.1rem; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>📋 Все анкеты</h1>
        <p>Всего: <?= count($applications) ?></p>
        <div class="btn-group">
            <a href="index.php">➕ Заполнить новую анкету</a>
            <a href="admin_login.php" class="admin-link">👑 Админ-панель</a>
        </div>
    </div>

    <?php if (empty($applications)): ?>
        <div class="card empty">
            <p style="font-size: 1.2rem;">😕 Нет сохранённых анкет</p>
            <p style="margin-top: 10px; color: #aaa;">Станьте первым — заполните анкету!</p>
            <a href="index.php" style="display: inline-block; margin-top: 20px; padding: 10px 25px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; text-decoration: none; border-radius: 8px;">Создать анкету</a>
        </div>
    <?php else: ?>
        <?php foreach ($applications as $app): ?>
            <div class="card">
                <div class="card-header">
                    <h3>📌 <?= htmlspecialchars($app['full_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <span class="id">ID: <?= (int)$app['id'] ?></span>
                </div>

                <div class="info-row">
                    <span class="info-label">📞 Телефон:</span>
                    <span class="info-value"><?= htmlspecialchars($app['phone'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">✉️ E-mail:</span>
                    <span class="info-value"><?= htmlspecialchars($app['email'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">🎂 Дата рождения:</span>
                    <span class="info-value"><?= date('d.m.Y', strtotime($app['birth_date'])) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">👤 Пол:</span>
                    <span class="info-value">
                        <span class="badge <?= $app['gender'] == 'male' ? 'badge-male' : 'badge-female' ?>">
                            <?= $app['gender'] == 'male' ? 'Мужской' : 'Женский' ?>
                        </span>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Модели:</span>
                    <span class="info-value">
                        <?php if (!empty($app['models'])): ?>
                            <?php foreach (explode(', ', $app['models']) as $lang): ?>
                                <span class="models"><?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </span>
                </div>
                <?php if (!empty($app['biography'])): ?>
                <div class="info-row">
                    <span class="info-label">📝 Биография:</span>
                    <span class="info-value"><?= nl2br(htmlspecialchars($app['biography'], ENT_QUOTES, 'UTF-8')) ?></span>
                </div>
                <?php endif; ?>
                <div class="info-row">
                    <span class="info-label">📄 Контракт:</span>
                    <span class="info-value">
                        <span class="badge badge-contract"><?= $app['contract_accepted'] ? '✅ Ознакомлен' : '❌ Не ознакомлен' ?></span>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">📅 Дата создания:</span>
                    <span class="info-value"><?= date('d.m.Y H:i:s', strtotime($app['created_at'])) ?></span>
                </div>

                <div class="edit-hint">
                    💡 <strong>Как отредактировать анкету:</strong>
                    Логин и пароль были отправлены вам при создании анкеты.
                    Если вы их потеряли — обратитесь к <a href="admin_login.php">администратору</a>.
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>