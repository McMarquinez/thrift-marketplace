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
                    <td style="padding:24px;">
                        <p style="margin:0;font-size:18px;font-weight:800;color:#0f5c47;">{{ $storeName }}</p>
                        <h1 style="margin:18px 0 0;font-size:22px;line-height:1.3;">Your order {{ $order->order_number }} was closed</h1>
                        <p style="margin:12px 0 0;font-size:15px;line-height:1.6;color:#3c4a45;">
                            We didn't receive your GCash payment of <strong>{{ $total }}</strong> before the payment window ended, so the order was closed and the items went back on sale. You haven't been charged.
                        </p>
                        @if (count($items) > 0)
                            <ul style="margin:14px 0 0;padding-left:18px;font-size:14px;line-height:1.6;color:#3c4a45;">
                                @foreach ($items as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <p style="margin:14px 0 0;font-size:15px;line-height:1.6;color:#3c4a45;">
                            <strong>Already paid?</strong> <a href="{{ $contactUrl }}" style="color:#0f5c47;">Contact us</a> with your GCash reference number and we'll sort it out.
                        </p>
                        <p style="margin:22px 0 0;">
                            <a href="{{ $shopUrl }}" style="display:inline-block;background:#0f5c47;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 20px;border-radius:10px;">Shop again</a>
                        </p>
                        <p style="margin:18px 0 0;font-size:13px;color:#6b7a74;">See all your orders: <a href="{{ $ordersUrl }}" style="color:#0f5c47;">My orders</a></p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
