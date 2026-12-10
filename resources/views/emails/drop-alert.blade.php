<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $storeName }}</title>
</head>
<body style="margin:0;padding:0;background:#f6f7f5;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#15211d;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f7f5;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e2e7e4;border-radius:16px;">
                <tr>
                    <td style="padding:24px 24px 8px;">
                        <p style="margin:0;font-size:18px;font-weight:800;color:#0f5c47;">{{ $storeName }}</p>
                        <p style="margin:18px 0 0;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#c2410c;">New drop is live</p>
                        <h1 style="margin:6px 0 0;font-size:24px;line-height:1.25;">Fresh steals just landed. Most are one of one.</h1>
                        @if (trim($intro) !== '')
                            <p style="margin:14px 0 0;font-size:15px;line-height:1.6;color:#3c4a45;">{!! nl2br(e($intro)) !!}</p>
                        @endif
                    </td>
                </tr>

                @if (count($products) > 0)
                    <tr>
                        <td style="padding:12px 16px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                @foreach (array_chunk($products, 2) as $row)
                                    <tr>
                                        @foreach ($row as $product)
                                            <td width="50%" valign="top" style="padding:8px;">
                                                <a href="{{ $product['url'] }}" style="text-decoration:none;color:#15211d;display:block;">
                                                    @if ($product['image'])
                                                        <img src="{{ $product['image'] }}" width="240" alt="{{ $product['name'] }}" style="display:block;width:100%;max-width:240px;height:auto;border-radius:10px;background:#f1f4f2;">
                                                    @endif
                                                    <p style="margin:8px 0 0;font-size:14px;font-weight:700;line-height:1.3;">{{ $product['name'] }}</p>
                                                    <p style="margin:4px 0 0;font-size:15px;">
                                                        <strong>{{ $product['price'] }}</strong>
                                                        @if ($product['retail'])
                                                            <span style="color:#66736e;text-decoration:line-through;font-size:13px;">&nbsp;{{ $product['retail'] }}</span>
                                                        @endif
                                                    </p>
                                                    @if ($product['percent'] > 0)
                                                        <p style="margin:2px 0 0;font-size:12px;font-weight:700;color:#c2410c;">{{ $product['percent'] }}% under retail</p>
                                                    @endif
                                                </a>
                                            </td>
                                        @endforeach
                                        @if (count($row) === 1)
                                            <td width="50%"></td>
                                        @endif
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                @endif

                <tr>
                    <td align="center" style="padding:20px 24px 28px;">
                        <a href="{{ $shopUrl }}" style="display:inline-block;padding:14px 28px;border-radius:12px;background:#0f5c47;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;">Shop the drop</a>
                        <p style="margin:12px 0 0;font-size:13px;color:#66736e;">First to check out gets it. We don't restock.</p>
                    </td>
                </tr>
            </table>

            <p style="max-width:560px;margin:16px auto 0;font-size:12px;line-height:1.6;color:#66736e;">
                You're getting this because you asked {{ $storeName }} to tell you about new drops.
                <a href="{{ $unsubscribeUrl }}" style="color:#66736e;">Unsubscribe</a>
            </p>
        </td>
    </tr>
</table>
</body>
</html>
