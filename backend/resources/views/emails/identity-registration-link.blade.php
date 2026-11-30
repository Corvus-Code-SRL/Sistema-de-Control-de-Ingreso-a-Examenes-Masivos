<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <title>Registro de identidad · SCIEM</title>
</head>
<body style="margin:0;padding:24px;background:#f5f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2933;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px;">
        <p style="margin:0 0 16px;font-size:18px;font-weight:bold;">SCIEM · Universidad Mayor de San Simón</p>
        <p style="margin:0 0 12px;">Hola, {{ $studentName }}:</p>
        <p style="margin:0 0 12px;">
            Su docente le pide registrar su número de CI y una foto de su rostro para el control de ingreso de
            sus exámenes.
        </p>
        <p style="margin:24px 0;text-align:center;">
            <a href="{{ $url }}" rel="noreferrer noopener"
               style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:bold;">
                Registrar mi identidad
            </a>
        </p>
        <p style="margin:0 0 12px;font-size:14px;">
            El enlace es personal, sirve una sola vez y vence el {{ $expiresAt }}. No lo reenvíe a nadie.
        </p>
        <p style="margin:0;font-size:12px;color:#52606d;">
            Si no esperaba este correo, ignórelo. SCIEM nunca le pedirá su contraseña por correo.
        </p>
    </div>
</body>
</html>
