<?php
// Use once after deployment, then DELETE this file.
echo '<h1>Cash Flow Empire installation check</h1>';
echo '<p>PHP: '.htmlspecialchars(PHP_VERSION).'</p>';
foreach (['pdo_mysql','curl','openssl','mbstring'] as $ext) {
 echo '<p>'.htmlspecialchars($ext).': '.(extension_loaded($ext)?'available':'MISSING').'</p>';
}
