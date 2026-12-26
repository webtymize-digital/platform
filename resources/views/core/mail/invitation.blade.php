<!DOCTYPE html>
<html lang="tr">
<body style="margin:0;padding:0;background:#F4F4F2;font-family:Arial,Helvetica,sans-serif;color:#1d1d2b;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F4F4F2;padding:32px 12px;">
    <tr><td align="center">
        <table width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:12px;overflow:hidden;">
            <tr><td style="background:#201F5B;color:#ffffff;padding:18px 28px;font-size:16px;font-weight:bold;">{{ $productName ?? 'Webtymize' }}</td></tr>
            <tr><td style="padding:28px;">
                <h1 style="margin:0 0 14px;font-size:20px;color:#201F5B;">@if ($productName){{ $productName }}'e katılım davetiniz var @else{{ $organizationName }} çalışma alanına davet edildiniz @endif</h1>
                <p style="margin:0 0 20px;line-height:1.6;color:#4a4a5a;">
                    Rolünüz: <strong>{{ $roleLabel }}</strong>. Daveti kabul etmek ve şifrenizi belirlemek için aşağıdaki butona tıklayın.
                </p>
                <p style="margin:0 0 24px;">
                    <a href="{{ $url }}" style="display:inline-block;background:#F26228;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold;">Daveti kabul et</a>
                </p>
                <p style="margin:0 0 8px;font-size:13px;color:#6b6b7b;">Bu bağlantı {{ $expiresAt->format('d.m.Y H:i') }} tarihine kadar geçerlidir ve yalnızca bir kez kullanılabilir.</p>
                <p style="margin:0;font-size:13px;color:#6b6b7b;word-break:break-all;">Buton çalışmazsa: {{ $url }}</p>
            </td></tr>
        </table>
        <p style="font-size:12px;color:#9a9aa8;margin:16px 0 0;">Bu daveti beklemiyorsanız e-postayı yok sayabilirsiniz.</p>
    </td></tr>
</table>
</body>
</html>
