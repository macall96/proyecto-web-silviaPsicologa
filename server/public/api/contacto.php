<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'method_not_allowed']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
if ($contentType !== 'application/json') {
    respond(415, ['error' => 'unsupported_content_type']);
}

$maxBytes = 32768;
$body = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
if ($body === false || strlen($body) > $maxBytes) {
    respond(413, ['error' => 'payload_too_large']);
}

$request = json_decode($body, true);
if (!is_array($request)) {
    respond(400, ['error' => 'invalid_json']);
}

$therapyOptions = [
    'anterior' => 'Ha hecho terapia anteriormente',
    'nunca' => 'Todavía no ha hecho terapia',
    'actual' => 'Está haciendo terapia actualmente',
];
$lengths = [
    'nombre' => 80,
    'apellidos' => 100,
    'email' => 254,
    'telefono' => 40,
    'disponibilidad' => 240,
    'motivo' => 3000,
    'terapia' => 20,
];

$fields = [];
foreach ($lengths as $field => $limit) {
    $value = $request[$field] ?? '';
    if (!is_string($value)) {
        respond(422, ['error' => 'invalid_fields']);
    }

    $value = trim($value);
    if (($field !== 'motivo' && $value === '') || mb_strlen($value, 'UTF-8') > $limit) {
        respond(422, ['error' => 'invalid_fields']);
    }

    $fields[$field] = $value;
}

if (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL) || !isset($therapyOptions[$fields['terapia']])) {
    respond(422, ['error' => 'invalid_fields']);
}

$mailPath = dirname(__DIR__, 2) . '/contact-mail';
$configPath = $mailPath . '/config.php';
$autoloadPath = $mailPath . '/vendor/autoload.php';
$isLocal = PHP_SAPI === 'cli-server';
$recipient = $isLocal ? 'miguelmagis@outlook.com' : 'psicosilviaht@gmail.com';
$preview = $isLocal && !is_file($configPath);

if (!is_readable($autoloadPath) || (!$preview && !is_readable($configPath))) {
    error_log('Faltan las dependencias o la configuración del formulario de contacto.');
    respond(503, ['error' => 'delivery_unavailable']);
}

try {
    require $autoloadPath;
    $mail = new PHPMailer(true);
    $mail->CharSet = PHPMailer::CHARSET_UTF8;

    if ($preview) {
        $mail->setFrom('contacto@silviapsicologa.com', 'Web de Silvia Hernández');
    } else {
        $config = require $configPath;
        $mail->isSMTP();
        $mail->Host = $config['host'];
        $mail->Port = $config['port'];
        $mail->SMTPSecure = $config['encryption'];
        $mail->SMTPAuth = true;
        $mail->Username = $config['username'];
        $mail->Password = $config['password'];
        $mail->Timeout = 10;
        $mail->setFrom($config['from'] ?? $mail->Username, 'Web de Silvia Hernández');
    }

    $mail->addAddress($recipient);
    $mail->addReplyTo($fields['email']);
    $mail->Subject = 'Nueva solicitud de contacto desde la web';
    $mail->Body = implode("\n", [
        'Nombre: ' . $fields['nombre'] . ' ' . $fields['apellidos'],
        'Correo electrónico: ' . $fields['email'],
        'Teléfono: ' . $fields['telefono'],
        'Disponibilidad: ' . $fields['disponibilidad'],
        'Experiencia con terapia: ' . $therapyOptions[$fields['terapia']],
        '',
        'Motivo de consulta:',
        $fields['motivo'] !== '' ? $fields['motivo'] : 'Sin indicar.',
    ]);

    if ($preview) {
        $mail->preSend();
        respond(200, ['delivery' => 'preview']);
    }

    $mail->send();
    respond(200, ['delivery' => 'sent']);
} catch (Throwable) {
    error_log('No se pudo preparar o enviar el correo del formulario de contacto.');
    respond(503, ['error' => 'delivery_unavailable']);
}
