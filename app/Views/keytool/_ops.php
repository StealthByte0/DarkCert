<?php
// Operaciones de keytool: ruta => [ícono, nombre, descripción]
return [
    'create'  => ['plus', '1 · Crear JKS', 'Genera la llave en un keystore nuevo y su CSR para enviarla a la CA.'],
    'csr'     => ['doc', '2 · CSR desde JKS', 'Genera (otra vez) la CSR desde un keystore que ya tienes.'],
    'import'  => ['upload', '3 · Importar firmado', 'Importa el certificado que regresó la CA, con su cadena, sobre la llave.'],
    'trust'   => ['shield', '4 · Truststore / cacerts', 'Agrega los certificados ROOT y CA al cacerts de Java o a un truststore nuevo.'],
    'pfx'     => ['box', 'PFX a JKS', 'Convierte un .pfx / .p12 en Java KeyStore.'],
    'inspect' => ['search', 'Inspeccionar', 'Muestra el contenido de un keystore (keytool -list -v).'],
];
