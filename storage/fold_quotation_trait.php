<?php

$traitPath = 'C:/xampp/htdocs/superadmin/app/Http/Controllers/SuperAdmin/Crm/Concerns/ManagesQuotations.php';
$controllerPath = 'C:/xampp/htdocs/superadmin/app/Http/Controllers/SuperAdmin/Crm/QuotationController.php';

$trait = str_replace("\r\n", "\n", file_get_contents($traitPath));
$start = strpos($trait, "trait ManagesQuotations\n{");
if ($start === false) {
    fwrite(STDERR, "trait start missing\n");
    exit(1);
}
$bodyStart = $start + strlen("trait ManagesQuotations\n{");
$end = strrpos($trait, "\n}");
$body = trim(substr($trait, $bodyStart, $end - $bodyStart));

$controller = str_replace("\r\n", "\n", file_get_contents($controllerPath));
$controller = str_replace("use App\\Http\\Controllers\\SuperAdmin\\Crm\\Concerns\\ManagesQuotations;\n", '', $controller);
$controller = str_replace("    use ManagesQuotations;\n\n", '', $controller);

$close = strrpos($controller, "\n}");
if ($close === false) {
    fwrite(STDERR, "controller close missing\n");
    exit(1);
}
$controller = substr($controller, 0, $close) . "\n" . $body . "\n}\n";
file_put_contents($controllerPath, $controller);
echo "folded\n";
