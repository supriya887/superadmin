<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reject Discount Request</title>
    <style>
        body { margin: 0; padding: 32px 16px; background: #f3f4f6; color: #111827; font-family: Arial, sans-serif; }
        main { max-width: 520px; margin: 0 auto; padding: 24px; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; }
        h1 { margin: 0 0 8px; font-size: 22px; }
        p { color: #4b5563; line-height: 1.5; }
        label { display: block; margin: 20px 0 8px; font-weight: 600; }
        textarea { box-sizing: border-box; width: 100%; min-height: 120px; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; font: inherit; }
        button { margin-top: 16px; padding: 10px 16px; border: 0; border-radius: 6px; background: #dc2626; color: #fff; font-weight: 600; cursor: pointer; }
        .error { color: #b91c1c; }
    </style>
</head>
<body>
    <main>
        <h1>Reject discount request</h1>
        <p>Quotation {{ $quotation->quotation_no ?: ('#' . $quotation->id) }}. A reason is required and will be sent to the requester.</p>
        @if ($errors->has('reason'))
            <p class="error">{{ $errors->first('reason') }}</p>
        @endif
        <form method="POST" action="{{ $actionUrl }}">
            @csrf
            <label for="reason">Rejection reason</label>
            <textarea id="reason" name="reason" required maxlength="2000">{{ old('reason') }}</textarea>
            <button type="submit">Reject request</button>
        </form>
    </main>
</body>
</html>
