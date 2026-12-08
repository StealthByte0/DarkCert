<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Response;

/** Referencia de comandos OpenSSL y keytool. */
final class ToolsController extends Controller
{
    public function openssl(): Response
    {
        return $this->view('tools/openssl', [
            'title'    => 'Comandos',
            'commands' => require BASE_PATH . '/config/openssl_commands.php',
        ]);
    }
}
