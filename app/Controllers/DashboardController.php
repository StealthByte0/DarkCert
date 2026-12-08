<?php

declare(strict_types=1);

namespace DarkCert\Controllers;

use DarkCert\Core\Controller;
use DarkCert\Core\Response;
use DarkCert\Services\IssuerService;
use DarkCert\Services\KeystoreService;
use DarkCert\Services\Process;

final class DashboardController extends Controller
{
    public function index(): Response
    {
        $openssl = Process::run([(string) config('binaries.openssl'), 'version'], [], null, 10);

        return $this->view('dashboard/index', [
            'title'          => 'Inicio',
            'opensslVersion' => $openssl['code'] === 0 ? trim($openssl['stdout']) : null,
            'keytool'        => (new KeystoreService())->available(),
            'pq'             => (new IssuerService())->pqSupported(),
        ]);
    }
}
