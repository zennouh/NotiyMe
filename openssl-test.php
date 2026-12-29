<?php
$key = openssl_pkey_new([
    "private_key_type" => OPENSSL_KEYTYPE_RSA,
    "private_key_bits" => 4096,
]);

var_dump($key);

while ($error = openssl_error_string()) {
    echo $error . PHP_EOL;
}
