<?php

declare(strict_types=1);

// Referencia rápida de comandos OpenSSL (pantalla "OpenSSL").
return [
    'Conversión de formatos' => [
        'DER a PEM'                         => 'openssl x509 -inform der -in certificate.der -out certificate.pem',
        'PEM a DER'                         => 'openssl x509 -outform der -in certificate.pem -out certificate.der',
        'PFX a PEM (sin cifrar la llave)'   => 'openssl pkcs12 -in certificate.pfx -out certificate.pem -nodes',
        'PFX a PEM (solo certificados)'     => 'openssl pkcs12 -in certificate.pfx -out certs.pem -nokeys',
        'PFX a PEM (solo llave)'            => 'openssl pkcs12 -in certificate.pfx -out key.pem -nocerts -nodes',
        'Certificado + llave a PFX'         => 'openssl pkcs12 -export -out certificate.pfx -inkey privateKey.key -in certificate.crt -certfile CACert.crt',
        'PFX viejo de Windows (RC2) a PEM'  => 'openssl pkcs12 -legacy -in old.pfx -out certificate.pem -nodes',
    ],
    'Generación' => [
        'Llave privada RSA 2048'            => 'openssl genpkey -algorithm RSA -out private_key.pem -pkeyopt rsa_keygen_bits:2048',
        'Llave privada EC P-256'            => 'openssl genpkey -algorithm EC -pkeyopt ec_paramgen_curve:P-256 -out ec_key.pem',
        'CSR a partir de una llave'         => 'openssl req -new -key private_key.pem -out csr.pem',
        'CSR con SAN en una línea'          => 'openssl req -new -newkey rsa:2048 -nodes -keyout server.key -out server.csr -subj "/CN=www.ejemplo.com" -addext "subjectAltName=DNS:www.ejemplo.com,DNS:ejemplo.com"',
        'Certificado autofirmado (1 año)'   => 'openssl req -x509 -newkey rsa:4096 -keyout key.pem -out cert.pem -days 365 -subj "/CN=localhost" -addext "subjectAltName=DNS:localhost"',
    ],
    'Verificación' => [
        'Ver contenido de un certificado'   => 'openssl x509 -in certificate.pem -text -noout',
        'Fecha de expiración'               => 'openssl x509 -enddate -noout -in certificate.pem',
        'Verificar contra la CA'            => 'openssl verify -CAfile ca.pem certificate.pem',
        'Ver y verificar una CSR'           => 'openssl req -verify -in csr.pem -text -noout',
        '¿La llave corresponde al cert?'    => 'openssl x509 -noout -pubkey -in cert.pem | openssl sha256 ; openssl pkey -pubout -in key.pem | openssl sha256',
        'Verificar llave RSA'               => 'openssl rsa -in private_key.pem -check -noout',
        'Verificar llave EC'                => 'openssl ec -in ec_key.pem -check -noout',
        'Información de un PKCS#12'         => 'openssl pkcs12 -info -in certificate.p12 -noout',
        'Certificado de un servidor remoto' => 'openssl s_client -connect servidor:443 -servername servidor -showcerts </dev/null',
    ],
    'Java keytool' => [
        'Ubicar el cacerts del Java activo' => 'echo "$(dirname "$(dirname "$(readlink -f "$(which java)")")")/lib/security/cacerts"',
        'Buscar todos los cacerts'          => "find / -xdev -name cacerts -path '*security*' 2>/dev/null",
        'Listar el cacerts del JDK activo'  => 'keytool -list -cacerts -storepass changeit',
        'Importar ROOT al cacerts'          => 'keytool -importcert -cacerts -storepass changeit -alias mi-root -file root.cer -noprompt',
        'Ver contenido de un JKS'           => 'keytool -list -v -keystore keystore.jks',
        'Borrar una entrada'                => 'keytool -delete -alias viejo -keystore keystore.jks',
        'Cambiar contraseña del keystore'   => 'keytool -storepasswd -keystore keystore.jks',
        'JKS a PKCS12'                      => 'keytool -importkeystore -srckeystore keystore.jks -destkeystore keystore.p12 -deststoretype PKCS12',
    ],
];
