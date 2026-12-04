<?php
require 'C:/wamp64/www/pms_badar/vendor/autoload.php';
$app = require 'C:/wamp64/www/pms_badar/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$c = \App\Models\Company::first();
echo "date_format=" . $c->date_format . " | moment=" . $c->moment_date_format . " | tz=" . $c->timezone . "\n";

// Check what now(company()->timezone)->format(company()->date_format) outputs
echo "now formatted=" . now($c->timezone)->format($c->date_format) . "\n";
echo "addDays(7) formatted=" . now($c->timezone)->addDays(7)->format($c->date_format) . "\n";
