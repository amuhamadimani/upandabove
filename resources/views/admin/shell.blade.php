<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Up+Above CMS</title>
<link rel="icon" href="/assets/cms-favicon.png" sizes="128x128" type="image/png">
<link rel="stylesheet" href="/admin/assets/cms.css">
</head>
<body class="h-full bg-white font-sans text-ink-900">

{{-- The whole CMS is drawn by app.js: one page, the screens switch on the address hash. --}}
<div id="app" class="grid h-dvh place-items-center text-sm text-ink-500">Loading the CMS…</div>

<script src="/admin/assets/icons.js"></script>
<script src="/admin/assets/app.js"></script>
</body>
</html>
