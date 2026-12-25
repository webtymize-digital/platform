<!DOCTYPE html>
<html lang="tr">
<body style="margin:0;padding:0;background:#F4F4F2;font-family:Arial,Helvetica,sans-serif;color:#1d1d2b;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F4F4F2;padding:32px 12px;">
    <tr><td align="center">
        <table width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:12px;overflow:hidden;">
            <tr><td style="background:#201F5B;color:#ffffff;padding:18px 28px;font-size:16px;font-weight:bold;">{{ $organizationName }}</td></tr>
            <tr><td style="padding:28px;">
                <h1 style="margin:0 0 14px;font-size:20px;color:#201F5B;">Şifre Sıfırlama</h1>
                <p style="margin:0 0 20px;line-height:1.6;color:#4a4a5a;">Merhaba {{ $userName }}, şifrenizi sıfırlamak için bir istek aldık. Yeni şifrenizi belirlemek için aşağıdaki butona tıklayın.</p>
                <p style="margin:0 0 24px;">
                    <a href="{{ $url }}" style="display:inline-block;background:#F26228;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold;">Yeni şifre belirle</a>
                </p>
                <p style="margin:0 0 8px;font-size:13px;color:#6b6b7b;">Bu bağlantı {{ $expiresInMinutes }} dakika geçerlidir ve bir kez kullanılabilir.</p>
                <p style="margin:0 0 8px;font-size:13px;color:#6b6b7b;">Bu isteği siz yapmadıysanız e-postayı yok sayın; şifreniz değişmez.</p>
                <p style="margin:0;font-size:13px;color:#6b6b7b;word-break:break-all;">Buton çalışmazsa: {{ $url }}</p>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
