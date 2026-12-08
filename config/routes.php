<?php

declare(strict_types=1);

use DarkCert\Controllers\AdminController;
use DarkCert\Controllers\AuthController;
use DarkCert\Controllers\CsrController;
use DarkCert\Controllers\DashboardController;
use DarkCert\Controllers\IssueController;
use DarkCert\Controllers\KeytoolController;
use DarkCert\Controllers\PemController;
use DarkCert\Controllers\ProfileController;
use DarkCert\Controllers\Pkcs12Controller;
use DarkCert\Controllers\ToolsController;
use DarkCert\Core\Router;

/*
 * Todas las rutas requieren sesión, excepto las marcadas con public: true.
 * Rol mínimo por defecto: admin. Las demás se abren explícitamente con role().
 * Todos los POST requieren token CSRF (lo valida App).
 */
return static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'showLogin'], public: true);
    $r->post('/login', [AuthController::class, 'login'], public: true);
    $r->get('/idioma', [AuthController::class, 'language'], public: true);

    // Cualquier usuario con sesión
    $r->role('consulta', static function (Router $r): void {
        $r->post('/logout', [AuthController::class, 'logout']);
        $r->get('/', [DashboardController::class, 'index']);
        $r->get('/perfil', [ProfileController::class, 'show']);
        $r->post('/perfil', [ProfileController::class, 'save']);
        $r->post('/perfil/password', [ProfileController::class, 'password']);
        $r->get('/openssl', [ToolsController::class, 'openssl']);
    });

    // Herramientas: operador o admin
    $r->role('operador', static function (Router $r): void {
        // Solicitudes
        $r->get('/csr', [CsrController::class, 'simpleForm']);
        $r->post('/csr', [CsrController::class, 'simple']);
        $r->get('/csr/san', [CsrController::class, 'sanForm']);
        $r->post('/csr/san', [CsrController::class, 'san']);

        // Emisión (funciones de Certkit-Blackforge)
        $r->get('/selfsigned', [IssueController::class, 'selfSignedForm']);
        $r->post('/selfsigned', [IssueController::class, 'selfSigned']);
        $r->get('/ca', [IssueController::class, 'caForm']);
        $r->post('/ca', [IssueController::class, 'ca']);
        $r->get('/sign', [IssueController::class, 'signForm']);
        $r->post('/sign', [IssueController::class, 'sign']);
        $r->get('/pq', [IssueController::class, 'pqForm']);
        $r->post('/pq', [IssueController::class, 'pq']);

        // Formatos
        $r->get('/pfx', [Pkcs12Controller::class, 'pfxForm']);
        $r->post('/pfx', [Pkcs12Controller::class, 'pfx']);
        $r->get('/p12', [Pkcs12Controller::class, 'p12Form']);
        $r->post('/p12', [Pkcs12Controller::class, 'p12']);
        $r->get('/pem', [PemController::class, 'form']);
        $r->post('/pem', [PemController::class, 'build']);

        // Java Keytool (funciones de CertWizard)
        $r->get('/keytool', [KeytoolController::class, 'index']);
        $r->get('/keytool/create', [KeytoolController::class, 'createForm']);
        $r->post('/keytool/create', [KeytoolController::class, 'create']);
        $r->get('/keytool/csr', [KeytoolController::class, 'csrForm']);
        $r->post('/keytool/csr', [KeytoolController::class, 'csr']);
        $r->get('/keytool/import', [KeytoolController::class, 'importForm']);
        $r->post('/keytool/import', [KeytoolController::class, 'import']);
        $r->get('/keytool/trust', [KeytoolController::class, 'trustForm']);
        $r->post('/keytool/trust', [KeytoolController::class, 'trust']);
        $r->get('/keytool/pfx', [KeytoolController::class, 'pfxForm']);
        $r->post('/keytool/pfx', [KeytoolController::class, 'pfx']);
        $r->get('/keytool/inspect', [KeytoolController::class, 'inspectForm']);
        $r->post('/keytool/inspect', [KeytoolController::class, 'inspect']);
    });

    // Administración: solo admin (el rol por defecto)
    $r->get('/admin/usuarios', [AdminController::class, 'users']);
    $r->get('/admin/usuarios/nuevo', [AdminController::class, 'createForm']);
    $r->get('/admin/usuarios/editar', [AdminController::class, 'editForm']);
    $r->post('/admin/usuarios/guardar', [AdminController::class, 'save']);
    $r->post('/admin/usuarios/estado', [AdminController::class, 'toggle']);
    $r->post('/admin/usuarios/reset', [AdminController::class, 'reset']);
    $r->get('/admin/bitacora', [AdminController::class, 'audit']);
};
