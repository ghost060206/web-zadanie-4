<?php
// Задание 4: с использованием Cookies и GET-редиректов

// Подключение к БД
$host = 'localhost';
$dbname = 'u82293';
$user = 'u82293';
$pass = '7537172';

// Функция для установки Cookies ошибок
function setErrorCookie($errors, $oldInput) {
    setcookie('form_errors', json_encode($errors), 0, '/');
    setcookie('old_input', json_encode($oldInput), 0, '/');
    // 0 = до конца сессии (при закрытии браузера)
}

// Функция для удаления Cookies ошибок
function clearErrorCookies() {
    setcookie('form_errors', '', time() - 3600, '/');
    setcookie('old_input', '', time() - 3600, '/');
}

// Функция для сохранения успешных данных в Cookies (на год)
function setSuccessCookies($data) {
    foreach ($data as $key => $value) {
        setcookie("saved_$key", htmlspecialchars($value), time() + 365*24*3600, '/');
    }
}

// Получение сохранённых значений из Cookies (для предзаполнения)
function getSavedValue($field, $default = '') {
    if (isset($_COOKIE["saved_$field"])) {
        return $_COOKIE["saved_$field"];
    }
    return $default;
}

// Определяем, была ли отправка формы (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Собираем данные
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $birth_date = $_POST['birth_date'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $selected_languages = $_POST['languages'] ?? [];
    $biography = trim($_POST['biography'] ?? '');
    $contract = isset($_POST['contract']) && $_POST['contract'] == '1';

    // Валидация (регулярные выражения)
    $errors = [];
    $oldInput = [
        'full_name' => $full_name,
        'phone' => $phone,
        'email' => $email,
        'birth_date' => $birth_date,
        'gender' => $gender,
        'languages' => $selected_languages,
        'biography' => $biography,
        'contract' => $contract
    ];

    // 1. ФИО: только буквы (русские/английские), пробелы, дефис, не длиннее 150
    if (empty($full_name)) {
        $errors['full_name'] = 'ФИО обязательно.';
    } elseif (strlen($full_name) > 150) {
        $errors['full_name'] = 'Не более 150 символов.';
    } elseif (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $full_name)) {
        $errors['full_name'] = 'Только буквы, пробелы, дефис.';
    }

    // 2. Телефон: цифры, +, -, пробелы, скобки, от 5 до 20 символов
    if (empty($phone)) {
        $errors['phone'] = 'Телефон обязателен.';
    } elseif (!preg_match('/^[\+0-9\(\)\s\-]{5,20}$/', $phone)) {
        $errors['phone'] = 'Некорректный формат телефона (цифры, +, -, пробелы, скобки).';
    }

    // 3. Email
    if (empty($email)) {
        $errors['email'] = 'Email обязателен.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Некорректный email.';
    }

    // 4. Дата рождения
    if (empty($birth_date)) {
        $errors['birth_date'] = 'Дата рождения обязательна.';
    } else {
        $d = DateTime::createFromFormat('Y-m-d', $birth_date);
        if (!$d || $d->format('Y-m-d') !== $birth_date) {
            $errors['birth_date'] = 'Неверный формат (ГГГГ-ММ-ДД).';
        } elseif ($d->diff(new DateTime())->y > 120) {
            $errors['birth_date'] = 'Возраст не может быть больше 120 лет.';
        }
    }

    // 5. Пол
    if (!in_array($gender, ['male', 'female', 'other'])) {
        $errors['gender'] = 'Выберите пол.';
    }

    // 6. Языки программирования (выбор из списка)
    if (empty($selected_languages)) {
        $errors['languages'] = 'Выберите хотя бы один язык.';
    } else {
        // Подключаемся к БД для получения разрешённых языков
        try {
            $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $stmt = $pdo->query("SELECT name FROM programming_languages");
            $allowed = $stmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($selected_languages as $lang) {
                if (!in_array($lang, $allowed)) {
                    $errors['languages'] = 'Выбран недопустимый язык.';
                    break;
                }
            }
        } catch (PDOException $e) {
            $errors['db'] = 'Ошибка подключения к БД при проверке языков.';
        }
    }

    // 7. Биография (не обязательна, но проверим длину)
    if (strlen($biography) > 5000) {
        $errors['biography'] = 'Биография не более 5000 символов.';
    }

    // 8. Контракт
    if (!$contract) {
        $errors['contract'] = 'Необходимо согласие с контрактом.';
    }

    // Если есть ошибки — сохраняем в Cookies и редиректим на GET
    if (!empty($errors)) {
        setErrorCookie($errors, $oldInput);
        header('Location: ' . $_SERVER['SCRIPT_NAME']);
        exit;
    }

    // Нет ошибок — сохраняем в БД и в Cookies успеха
    try {
        $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->beginTransaction();
        $sql = "INSERT INTO users (full_name, phone, email, birth_date, gender, biography, contract_accepted)
                VALUES (:full_name, :phone, :email, :birth_date, :gender, :biography, :contract)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':full_name' => $full_name,
            ':phone' => $phone,
            ':email' => $email,
            ':birth_date' => $birth_date,
            ':gender' => $gender,
            ':biography' => $biography,
            ':contract' => $contract ? 1 : 0
        ]);
        $user_id = $pdo->lastInsertId();

        $lang_stmt = $pdo->prepare("INSERT INTO user_languages (user_id, language_id)
                                    SELECT :uid, id FROM programming_languages WHERE name = :lang");
        foreach ($selected_languages as $lang) {
            $lang_stmt->execute([':uid' => $user_id, ':lang' => $lang]);
        }
        $pdo->commit();

        // Сохраняем данные в Cookies на год
        $successData = [
            'full_name' => $full_name,
            'phone' => $phone,
            'email' => $email,
            'birth_date' => $birth_date,
            'gender' => $gender,
            'languages' => implode(',', $selected_languages),
            'biography' => $biography,
            'contract' => $contract ? '1' : ''
        ];
        setSuccessCookies($successData);

        // Редирект на GET с сообщением об успехе
        setcookie('success_message', 'Данные успешно сохранены!', time() + 5, '/'); // на 5 секунд
        header('Location: ' . $_SERVER['SCRIPT_NAME']);
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        setErrorCookie(['db' => 'Ошибка БД: ' . $e->getMessage()], $oldInput);
        header('Location: ' . $_SERVER['SCRIPT_NAME']);
        exit;
    }
}

// ------------------ GET-запрос (показ формы) ------------------
// Читаем Cookies ошибок и введённые ранее данные
$errors = [];
$old = [];
if (isset($_COOKIE['form_errors'])) {
    $errors = json_decode($_COOKIE['form_errors'], true) ?? [];
    $old = json_decode($_COOKIE['old_input'], true) ?? [];
    clearErrorCookies(); // удаляем после чтения
}

// Сообщение об успехе
$success_message = '';
if (isset($_COOKIE['success_message'])) {
    $success_message = $_COOKIE['success_message'];
    setcookie('success_message', '', time() - 3600, '/');
}

// Получение сохранённых данных из Cookies (годовые) для предзаполнения,
// но только если нет старых данных из ошибок (приоритет у старых)
$saved = [];
if (empty($old)) {
    foreach (['full_name', 'phone', 'email', 'birth_date', 'gender', 'biography', 'contract'] as $field) {
        $val = getSavedValue($field);
        if ($val !== '') $saved[$field] = $val;
    }
    $saved['languages'] = getSavedValue('languages');
    if ($saved['languages']) $saved['languages'] = explode(',', $saved['languages']);
    else $saved['languages'] = [];
} else {
    $saved = $old;
}

// Значения для полей (приоритет: старые из ошибок -> сохранённые -> пусто)
function getFieldValue($field, $saved, $old) {
    if (isset($old[$field])) return htmlspecialchars($old[$field]);
    if (isset($saved[$field])) return htmlspecialchars($saved[$field]);
    return '';
}
$value_full_name = getFieldValue('full_name', $saved, $old);
$value_phone = getFieldValue('phone', $saved, $old);
$value_email = getFieldValue('email', $saved, $old);
$value_birth_date = getFieldValue('birth_date', $saved, $old);
$value_gender = getFieldValue('gender', $saved, $old);
$value_biography = getFieldValue('biography', $saved, $old);
$value_contract = (getFieldValue('contract', $saved, $old) == '1') ? 'checked' : '';
$selected_languages_old = isset($old['languages']) ? (array)$old['languages'] : (isset($saved['languages']) ? (array)$saved['languages'] : []);

// Для подсветки ошибок — класс error-input
function errorClass($field, $errors) {
    return isset($errors[$field]) ? 'error-input' : '';
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Задание 4 - Анкета с Cookies</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .error-input {
            border: 2px solid red !important;
            background-color: #ffe6e6;
        }
        .error-message {
            color: red;
            font-size: 14px;
            margin-top: 5px;
        }
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
<div class="container">
    <h1>Анкета (с Cookies)</h1>

    <?php if ($success_message): ?>
        <div class="success-message">✅ <?= htmlspecialchars($success_message) ?></div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="error-message" style="margin-bottom: 20px;">Пожалуйста, исправьте ошибки в форме.</div>
    <?php endif; ?>

    <form method="POST" action="">
        <label>ФИО *</label>
        <input type="text" name="full_name" class="<?= errorClass('full_name', $errors) ?>" value="<?= $value_full_name ?>">
        <?php if (isset($errors['full_name'])): ?>
            <div class="error-message"><?= $errors['full_name'] ?></div>
        <?php endif; ?>

        <label>Телефон *</label>
        <input type="tel" name="phone" class="<?= errorClass('phone', $errors) ?>" value="<?= $value_phone ?>">
        <?php if (isset($errors['phone'])): ?>
            <div class="error-message"><?= $errors['phone'] ?></div>
        <?php endif; ?>

        <label>Email *</label>
        <input type="email" name="email" class="<?= errorClass('email', $errors) ?>" value="<?= $value_email ?>">
        <?php if (isset($errors['email'])): ?>
            <div class="error-message"><?= $errors['email'] ?></div>
        <?php endif; ?>

        <label>Дата рождения *</label>
        <input type="date" name="birth_date" class="<?= errorClass('birth_date', $errors) ?>" value="<?= $value_birth_date ?>">
        <?php if (isset($errors['birth_date'])): ?>
            <div class="error-message"><?= $errors['birth_date'] ?></div>
        <?php endif; ?>

        <label>Пол *</label>
        <div class="radio-group">
            <label><input type="radio" name="gender" value="male" <?= $value_gender == 'male' ? 'checked' : '' ?>> Мужской</label>
            <label><input type="radio" name="gender" value="female" <?= $value_gender == 'female' ? 'checked' : '' ?>> Женский</label>
            <label><input type="radio" name="gender" value="other" <?= $value_gender == 'other' ? 'checked' : '' ?>> Другой</label>
        </div>
        <?php if (isset($errors['gender'])): ?>
            <div class="error-message"><?= $errors['gender'] ?></div>
        <?php endif; ?>

        <label>Любимые языки программирования *</label>
        <select name="languages[]" multiple class="<?= errorClass('languages', $errors) ?>">
            <?php
            try {
                $pdo_temp = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
                $langs = $pdo_temp->query("SELECT name FROM programming_languages ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($langs as $lang) {
                    $selected = in_array($lang, $selected_languages_old) ? 'selected' : '';
                    echo "<option value=\"" . htmlspecialchars($lang) . "\" $selected>" . htmlspecialchars($lang) . "</option>";
                }
            } catch (Exception $e) { echo "<option disabled>Ошибка загрузки языков</option>"; }
            ?>
        </select>
        <?php if (isset($errors['languages'])): ?>
            <div class="error-message"><?= $errors['languages'] ?></div>
        <?php endif; ?>

        <label>Биография</label>
        <textarea name="biography" rows="5" class="<?= errorClass('biography', $errors) ?>"><?= $value_biography ?></textarea>
        <?php if (isset($errors['biography'])): ?>
            <div class="error-message"><?= $errors['biography'] ?></div>
        <?php endif; ?>

        <div class="checkbox-group">
            <label><input type="checkbox" name="contract" value="1" <?= $value_contract ?> > Я соглашаюсь с условиями контракта *</label>
        </div>
        <?php if (isset($errors['contract'])): ?>
            <div class="error-message"><?= $errors['contract'] ?></div>
        <?php endif; ?>

        <button type="submit">Сохранить</button>
    </form>
</div>
</body>
</html>
