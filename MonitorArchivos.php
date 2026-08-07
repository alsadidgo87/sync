<?php
/** 
 * SyncMaster PHP v4.5 - Suite de Sincronización (Optimizando v5)
 * Single File Application
 * PHP 8.0+ | jQuery | CSS3
 */
// --- CONFIGURACIÓN ---
error_reporting( E_ALL );
ini_set( 'display_errors', 0 );
ini_set( 'max_execution_time', 600 );
ini_set( 'memory_limit', '512M' );
header( 'X-Frame-Options: SAMEORIGIN' );
header( 'Content-Type: text/html; charset=utf-8' );

define( 'BASE_DIR', __DIR__ );
define( 'CONFIG_DIR', BASE_DIR . '/_configs' );
define( 'GLOBAL_EXCLUDES_FILE', CONFIG_DIR . '/global_excludes.json' );
define( 'AUTH_FILE', CONFIG_DIR . '/auth.json' );

if ( !is_dir( CONFIG_DIR ) )mkdir( CONFIG_DIR, 0770, true );

// --- SESIÓN / AUTENTICACIÓN ---
// Todas las acciones (salvo 'setup_auth' y 'login') exigen una sesión autenticada
// y un token CSRF válido. Las rutas A/B se validan además contra una lista blanca
// de directorios permitidos configurada en AUTH_FILE (ver FileSystemTool::assertPathAllowed).
$__isHttps = ( !empty( $_SERVER[ 'HTTPS' ] ) && $_SERVER[ 'HTTPS' ] !== 'off' )
    || ( ( $_SERVER[ 'HTTP_X_FORWARDED_PROTO' ] ?? '' ) === 'https' );
session_name( 'SMSESSID' );
session_set_cookie_params( [
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => $__isHttps,
] );
session_start();

// --- BACKEND ---

class FileSystemTool {

    private $systemExcludes = [ '.git', '.idea', '.vscode', 'RESPALDO', 'thumbs.db', 'desktop.ini', '.DS_Store' ];
    private $textExtensions = [ 'php', 'js', 'css', 'html', 'txt', 'json', 'xml', 'sql', 'md', 'vue', 'ts', 'ini', 'csv' ];

    public function handleRequest() {
        $action = $_POST[ 'action' ] ?? '';

        try {
            if ( $action === 'setup_auth' ) { $this->setupAuth(); return; }
            if ( $action === 'login' ) { $this->login(); return; }

            if ( !self::isAuthConfigured() ) {
                $this->sendJson( [ 'status' => 'error', 'message' => 'La seguridad del servidor aún no está configurada. Recarga la página.' ], 403 );
            }
            if ( empty( $_SESSION[ 'sm_auth' ] ) ) {
                $this->sendJson( [ 'status' => 'error', 'message' => 'Sesión no autenticada. Vuelve a iniciar sesión.' ], 401 );
            }
            if ( $action === 'logout' ) { $this->logout(); return; }
            if ( !hash_equals( (string)( $_SESSION[ 'csrf' ] ?? '' ), (string)( $_POST[ 'csrf' ] ?? '' ) ) ) {
                $this->sendJson( [ 'status' => 'error', 'message' => 'Token de seguridad inválido. Recarga la página e intenta de nuevo.' ], 403 );
            }

            switch ( $action ) {
                case 'change_password':
                    $this->changePassword();
                    break;
                case 'get_security_info':
                    $this->getSecurityInfo();
                    break;
                case 'update_allowed_roots':
                    $this->updateAllowedRoots();
                    break;
                case 'scan':
                    $this->scanDirectories();
                    break;
                case 'scan_prepare':
                    $this->prepareParallelScan();
                    break;
                case 'scan_batch':
                    $this->processParallelScanBatch();
                    break;
                case 'scan_finish':
                    $this->finishParallelScan();
                    break;
                case 'diff':
                    $this->getDiff();
                    break;
                case 'copy':
                    $this->copyFile();
                    break;
                case 'save_profile':
                    $this->saveProfile();
                    break;
                case 'load_profile':
                    $this->loadProfile();
                    break;
                case 'delete_profile':
                    $this->deleteProfile();
                    break;
                case 'list_profiles':
                    $this->listProfiles();
                    break;
                case 'save_selection':
                    $this->saveSelection();
                    break;
                case 'save_global_excludes':
                    $this->saveGlobalExcludes();
                    break;
                case 'load_global_excludes':
                    $this->loadGlobalExcludes();
                    break;
                case 'list_backups':
                    $this->listBackups();
                    break;
                case 'restore_backup':
                    $this->restoreBackup();
                    break;
                case 'cleanup_backups':
                    $this->cleanupBackups();
                    break;
                default:
                    break;
            }
        } catch ( Throwable $e ) {
            $this->sendJson([
                'status' => 'error',
                'message' => $this->utf8Msg($e->getMessage()),
            ], 500);
        }
    }

    // --- AUTENTICACIÓN Y RESTRICCIÓN DE RUTAS ---

    public static function isAuthConfigured(): bool {
        return is_file( AUTH_FILE );
    }

    private static function renderAuthShell( string $title, string $bodyHtml, string $script ): void {
        ?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars( $title, ENT_QUOTES, 'UTF-8' ) ?> · SyncMaster</title>
<style>
  :root { color-scheme: dark; }
  * { box-sizing: border-box; }
  body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; background:#12151c; color:#e6e8ee; font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif; }
  .card { width:min(420px,92vw); background:#1a1e28; border:1px solid #2a2f3d; border-radius:12px; padding:28px 26px; box-shadow:0 20px 60px rgba(0,0,0,.4); }
  .card h1 { font-size:1.15rem; margin:0 0 4px; display:flex; align-items:center; gap:8px; }
  .card p.sub { margin:0 0 20px; color:#98a1b3; font-size:.88rem; }
  label { display:block; font-size:.82rem; margin:14px 0 6px; color:#c3c9d6; }
  input[type=password], input[type=text], textarea { width:100%; padding:10px 12px; border-radius:8px; border:1px solid #333a4a; background:#12151c; color:#e6e8ee; font-size:.92rem; font-family:inherit; }
  textarea { min-height:90px; resize:vertical; font-family:ui-monospace,Consolas,monospace; font-size:.82rem; }
  button { width:100%; margin-top:20px; padding:11px; border:none; border-radius:8px; background:#4f7cff; color:#fff; font-size:.95rem; font-weight:600; cursor:pointer; }
  button:hover { background:#3f68e6; }
  button:disabled { opacity:.6; cursor:default; }
  .msg { margin-top:14px; font-size:.85rem; padding:10px 12px; border-radius:8px; display:none; }
  .msg.error { display:block; background:#3a1c22; color:#ff9aa8; border:1px solid #5c2733; }
  .hint { font-size:.76rem; color:#7a8296; margin-top:6px; }
</style>
</head>
<body>
<div class="card">
<?= $bodyHtml ?>
<div class="msg error" id="authMsg"></div>
</div>
<script>
function authPost(action, data) {
    const body = new URLSearchParams(Object.assign({ action }, data));
    return fetch('', { method: 'POST', body, credentials: 'same-origin' }).then(r => r.json());
}
<?= $script ?>
</script>
</body>
</html>
<?php
    }

    public static function renderSetupPage(): void {
        $body = '<h1>🔒 Configuración inicial</h1>'
              . '<p class="sub">Define la contraseña de acceso y los directorios que esta herramienta podrá leer/escribir. Esto solo se pide una vez.</p>'
              . '<form id="setupForm">'
              . '<label for="password">Contraseña (mínimo 10 caracteres)</label>'
              . '<input type="password" id="password" autocomplete="new-password" required minlength="10">'
              . '<label for="allowedRoots">Directorios permitidos (uno por línea)</label>'
              . '<textarea id="allowedRoots" placeholder="/var/www/origen&#10;/var/www/destino" required></textarea>'
              . '<div class="hint">Solo se podrán analizar/copiar/restaurar archivos dentro de estas rutas o sus subcarpetas.</div>'
              . '<button type="submit">Guardar y entrar</button>'
              . '</form>';
        $script = <<<'JS'
document.getElementById('setupForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button');
    btn.disabled = true;
    authPost('setup_auth', { password: document.getElementById('password').value, allowedRoots: document.getElementById('allowedRoots').value })
        .then(res => {
            if (res.status === 'success') { location.reload(); return; }
            btn.disabled = false;
            const m = document.getElementById('authMsg'); m.textContent = res.message || 'Error desconocido.'; m.style.display = 'block';
        })
        .catch(() => { btn.disabled = false; const m = document.getElementById('authMsg'); m.textContent = 'Fallo de red.'; m.style.display = 'block'; });
});
JS;
        self::renderAuthShell( 'Configuración inicial', $body, $script );
    }

    public static function renderLoginPage(): void {
        $body = '<h1>🔒 SyncMaster</h1>'
              . '<p class="sub">Ingresa la contraseña para continuar.</p>'
              . '<form id="loginForm">'
              . '<label for="password">Contraseña</label>'
              . '<input type="password" id="password" autocomplete="current-password" autofocus required>'
              . '<button type="submit">Entrar</button>'
              . '</form>';
        $script = <<<'JS'
document.getElementById('loginForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button');
    btn.disabled = true;
    authPost('login', { password: document.getElementById('password').value })
        .then(res => {
            if (res.status === 'success') { location.reload(); return; }
            btn.disabled = false;
            const m = document.getElementById('authMsg'); m.textContent = res.message || 'Error desconocido.'; m.style.display = 'block';
        })
        .catch(() => { btn.disabled = false; const m = document.getElementById('authMsg'); m.textContent = 'Fallo de red.'; m.style.display = 'block'; });
});
JS;
        self::renderAuthShell( 'Iniciar sesión', $body, $script );
    }

    private static function readAuthFile(): array {
        if ( !is_file( AUTH_FILE ) ) return [];
        $data = json_decode( (string)@file_get_contents( AUTH_FILE ), true );
        return is_array( $data ) ? $data : [];
    }

    /**
     * Configuración inicial (contraseña + directorios permitidos). Solo puede
     * ejecutarse una vez: si AUTH_FILE ya existe, se rechaza para impedir que
     * alguien reconfigure la seguridad sin sesión autenticada.
     */
    private function setupAuth(): void {
        if ( self::isAuthConfigured() ) {
            $this->sendJson( [ 'status' => 'error', 'message' => 'La seguridad ya fue configurada.' ], 403 );
        }

        $password = (string)( $_POST[ 'password' ] ?? '' );
        if ( strlen( $password ) < 10 ) {
            throw new Exception( 'La contraseña debe tener al menos 10 caracteres.' );
        }

        $roots = $this->parseRootsList( $_POST[ 'allowedRoots' ] ?? '' );
        if ( empty( $roots ) ) {
            throw new Exception( 'Debes indicar al menos un directorio permitido.' );
        }

        $this->atomicWriteJson( AUTH_FILE, [
            'passwordHash' => password_hash( $password, PASSWORD_DEFAULT ),
            'allowedRoots' => $roots,
        ] );
        @chmod( AUTH_FILE, 0600 );

        session_regenerate_id( true );
        $_SESSION[ 'sm_auth' ] = true;
        $_SESSION[ 'csrf' ] = bin2hex( random_bytes( 32 ) );
        $this->sendJson( [ 'status' => 'success', 'csrf' => $_SESSION[ 'csrf' ] ] );
    }

    private function login(): void {
        if ( !self::isAuthConfigured() ) {
            $this->sendJson( [ 'status' => 'error', 'message' => 'La seguridad del servidor aún no está configurada.' ], 403 );
        }

        $auth = self::readAuthFile();
        $password = (string)( $_POST[ 'password' ] ?? '' );

        if ( $password === '' || !password_verify( $password, (string)( $auth[ 'passwordHash' ] ?? '' ) ) ) {
            usleep( 400000 ); // Frena intentos de fuerza bruta sin bloquear la cuenta.
            $this->sendJson( [ 'status' => 'error', 'message' => 'Contraseña incorrecta.' ], 401 );
        }

        session_regenerate_id( true );
        $_SESSION[ 'sm_auth' ] = true;
        $_SESSION[ 'csrf' ] = bin2hex( random_bytes( 32 ) );
        $this->sendJson( [ 'status' => 'success', 'csrf' => $_SESSION[ 'csrf' ] ] );
    }

    private function logout(): void {
        $_SESSION = [];
        session_destroy();
        $this->sendJson( [ 'status' => 'success' ] );
    }

    private function changePassword(): void {
        $auth = self::readAuthFile();
        $current = (string)( $_POST[ 'currentPassword' ] ?? '' );
        $new = (string)( $_POST[ 'newPassword' ] ?? '' );

        if ( !password_verify( $current, (string)( $auth[ 'passwordHash' ] ?? '' ) ) ) {
            throw new Exception( 'La contraseña actual no es correcta.' );
        }
        if ( strlen( $new ) < 10 ) {
            throw new Exception( 'La nueva contraseña debe tener al menos 10 caracteres.' );
        }

        $auth[ 'passwordHash' ] = password_hash( $new, PASSWORD_DEFAULT );
        $this->atomicWriteJson( AUTH_FILE, $auth );
        $this->sendJson( [ 'status' => 'success' ] );
    }

    private function getSecurityInfo(): void {
        $auth = self::readAuthFile();
        $this->sendJson( [
            'status' => 'success',
            'allowedRoots' => is_array( $auth[ 'allowedRoots' ] ?? null ) ? array_values( $auth[ 'allowedRoots' ] ) : [],
        ] );
    }

    private function updateAllowedRoots(): void {
        $auth = self::readAuthFile();
        $roots = $this->parseRootsList( $_POST[ 'allowedRoots' ] ?? '' );
        if ( empty( $roots ) ) throw new Exception( 'Debes indicar al menos un directorio permitido.' );

        $auth[ 'allowedRoots' ] = $roots;
        $this->atomicWriteJson( AUTH_FILE, $auth );
        self::$allowedRootsCache = null;
        $this->sendJson( [ 'status' => 'success', 'allowedRoots' => $roots ] );
    }

    /** Convierte un textarea (una ruta por línea) en una lista de directorios existentes y normalizados. */
    private function parseRootsList( $raw ): array {
        $lines = preg_split( '/\r\n|\r|\n/', (string)$raw ) ?: [];
        $roots = [];
        foreach ( $lines as $line ) {
            $line = $this->normalizePath( $line );
            if ( $line === '' ) continue;
            if ( !is_dir( $line ) ) throw new Exception( "El directorio no existe o no es accesible: {$line}" );
            $real = @realpath( $line );
            $roots[] = $real !== false ? str_replace( '\\', '/', $real ) : $line;
        }
        return array_values( array_unique( $roots ) );
    }

    private static ?array $allowedRootsCache = null;

    private function getAllowedRoots(): array {
        if ( self::$allowedRootsCache !== null ) return self::$allowedRootsCache;
        $auth = self::readAuthFile();
        $roots = is_array( $auth[ 'allowedRoots' ] ?? null ) ? $auth[ 'allowedRoots' ] : [];
        return self::$allowedRootsCache = array_values( array_filter( array_map(
            fn( $r ) => $this->normalizePath( (string)$r ),
            $roots
        ) ) );
    }

    private function isPathWithinAllowedRoots( string $path ): bool {
        $roots = $this->getAllowedRoots();
        if ( empty( $roots ) ) return false; // Denegar por defecto si no hay lista blanca.

        $normalized = $this->normalizePath( $path );
        if ( $normalized === '' ) return false;
        $real = @realpath( $normalized );
        $candidate = $real !== false ? str_replace( '\\', '/', $real ) : $normalized;
        $caseInsensitive = DIRECTORY_SEPARATOR === '\\';

        foreach ( $roots as $root ) {
            $realRoot = @realpath( $root );
            $rootNorm = $realRoot !== false ? str_replace( '\\', '/', $realRoot ) : $root;
            if ( $rootNorm === '' ) continue;

            if ( $caseInsensitive ) {
                if ( strcasecmp( $candidate, $rootNorm ) === 0 || stripos( $candidate, $rootNorm . '/' ) === 0 ) return true;
            } else {
                if ( $candidate === $rootNorm || strpos( $candidate, $rootNorm . '/' ) === 0 ) return true;
            }
        }
        return false;
    }

    /** Debe llamarse con toda ruta base (pathA/pathB/root) recibida del cliente antes de tocar el filesystem. */
    private function assertPathAllowed( string $path, string $label ): void {
        if ( $path === '' ) return;
        if ( !$this->isPathWithinAllowedRoots( $path ) ) {
            throw new Exception( "{$label} no está dentro de los directorios permitidos por el servidor." );
        }
    }

    private function sendJson(array $payload, int $httpCode = 200): void {
        if (!headers_sent()) {
            http_response_code($httpCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );

        if ($json === false) {
            $json = '{"status":"error","message":"No se pudo serializar la respuesta JSON."}';
        }

        echo $json;
        exit;
    }

    private function utf8Msg($value): string {
        $text = (string)$value;
        if ($text === '' || preg_match('//u', $text) === 1) return $text;

        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($text, 'UTF-8', ['UTF-8', 'Windows-1252', 'ISO-8859-1']);
        }

        if (function_exists('iconv')) {
            foreach (['Windows-1252', 'ISO-8859-1'] as $sourceEncoding) {
                $converted = @iconv($sourceEncoding, 'UTF-8//IGNORE', $text);
                if ($converted !== false) return $converted;
            }
        }

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? '';
    }

    private function normalizePath( $path ) {
        return rtrim( str_replace( '\\', '/', trim( $path ) ), '/' );
    }

    // --- LOGIC: EXCLUSIONES & SCANNER ---
    /*
     * SINTAXIS DE EXCLUSIONES
     *
     *  *           Cualquier cantidad de caracteres, excepto separadores de ruta.
     *              Ejemplos: *.log, temp_*.php
     *
     *  **          Cualquier cantidad de caracteres, incluyendo subdirectorios.
     *              Ejemplos: cache/(doble asterisco), (doble asterisco)/vendor/(doble asterisco)
     *
     *  #           Exactamente un dígito del 0 al 9.
     *              Ejemplo: archivo#.txt coincide con archivo7.txt.
     *
     *  N#          Exactamente N dígitos consecutivos.
     *              Ejemplo: DocumentosPension6#.php coincide con
     *              DocumentosPension261125.php.
     *
     *  @           Exactamente una letra Unicode.
     *              Ejemplo: modulo@.php coincide con moduloA.php.
     *
     *  N@          Exactamente N letras Unicode consecutivas.
     *              Ejemplo: reporte3@.txt coincide con reporteABC.txt.
     *
     *  %           Exactamente un carácter alfanumérico Unicode.
     *              Ejemplo: clave%.txt coincide con claveA.txt o clave7.txt.
     *
     *  N%          Exactamente N caracteres alfanuméricos Unicode.
     *              Ejemplo: archivo8%.dat coincide con archivoA7B9C2D4.dat.
     *
     *  ?           Exactamente un carácter, excepto separadores de ruta.
     *              Ejemplo: foto?.jpg
     *
     *  [abc]       Un carácter incluido en el conjunto.
     *              Ejemplo: reporte[ABC].csv
     *
     *  [a-z]       Un carácter incluido en el rango.
     *              Ejemplo: modulo[a-f].php
     *
     *  [!abc]      Un carácter que no pertenezca al conjunto.
     *              Ejemplo: archivo[!0-9].txt
     *
     *  {a,b,c}     Una de varias alternativas literales.
     *              Ejemplo: *.{log,tmp,bak}
     *
     *  \           Escapa el siguiente carácter especial y lo trata como literal.
     *              Ejemplo: archivo\#.txt busca literalmente archivo#.txt.
     *              Para escribir un número literal justo antes de #, @ o %, escape
     *              el número: version\6#.txt = "version6" seguido de un dígito.
     *
     *  / al final  La regla se aplica exclusivamente a directorios.
     *              Ejemplos: cache/, temp_#/
     *
     * Las comparaciones no distinguen mayúsculas de minúsculas.
     * En las rutas se normalizan automáticamente los separadores \ y /.
     */
    private function matchMask( $pattern, $string ) {
        $pattern = trim( (string)$pattern );
        $string = ltrim( str_replace( '\\', '/', (string)$string ), './' );

        if ( $pattern === '' ) return false;

        $pattern = ltrim( $pattern, './' );
        $regex = '';
        $length = strlen( $pattern );

        for ( $i = 0; $i < $length; $i++ ) {
            $char = $pattern[ $i ];

            if ( $char === '\\' ) {
                if ( $i + 1 < $length ) {
                    $regex .= preg_quote( $pattern[ ++$i ], '~' );
                } else {
                    $regex .= '\\\\';
                }
                continue;
            }

            /*
             * Un número inmediatamente antes de #, @ o % funciona como cantidad.
             * 6# = seis dígitos, 3@ = tres letras, 8% = ocho alfanuméricos.
             */
            if ( ctype_digit( $char ) ) {
                $numberStart = $i;
                while ( $i + 1 < $length && ctype_digit( $pattern[ $i + 1 ] ) ) $i++;

                $countText = substr( $pattern, $numberStart, $i - $numberStart + 1 );
                $nextToken = $i + 1 < $length ? $pattern[ $i + 1 ] : '';
                $count = (int)$countText;

                if ( $count >= 1 && $count <= 1000 && in_array( $nextToken, [ '#', '@', '%' ], true ) ) {
                    if ( $nextToken === '#' ) {
                        $regex .= '\\d{' . $count . '}';
                    } elseif ( $nextToken === '@' ) {
                        $regex .= '\\p{L}{' . $count . '}';
                    } else {
                        $regex .= '[\\p{L}\\p{N}]{' . $count . '}';
                    }

                    $i++;
                    continue;
                }

                $regex .= preg_quote( $countText, '~' );
                continue;
            }

            if ( $char === '*' ) {
                if ( $i + 1 < $length && $pattern[ $i + 1 ] === '*' ) {
                    while ( $i + 1 < $length && $pattern[ $i + 1 ] === '*' ) $i++;
                    $regex .= '.*';
                } else {
                    $regex .= '[^/]*';
                }
                continue;
            }

            if ( $char === '#' ) {
                $regex .= '\\d';
                continue;
            }

            if ( $char === '@' ) {
                $regex .= '\\p{L}';
                continue;
            }

            if ( $char === '%' ) {
                $regex .= '[\\p{L}\\p{N}]';
                continue;
            }

            if ( $char === '?' ) {
                $regex .= '[^/]';
                continue;
            }

            if ( $char === '[' ) {
                $closing = strpos( $pattern, ']', $i + 1 );
                if ( $closing !== false ) {
                    $class = substr( $pattern, $i + 1, $closing - $i - 1 );
                    if ( $class !== '' ) {
                        $negated = $class[ 0 ] === '!';
                        if ( $negated ) $class = substr( $class, 1 );

                        $class = str_replace(
                            [ '\\', ']', '~' ],
                            [ '\\\\', '\\]', '\\~' ],
                            $class
                        );

                        $regex .= '[' . ( $negated ? '^' : '' ) . $class . ']';
                        $i = $closing;
                        continue;
                    }
                }

                $regex .= '\\[';
                continue;
            }

            if ( $char === '{' ) {
                $closing = strpos( $pattern, '}', $i + 1 );
                if ( $closing !== false ) {
                    $content = substr( $pattern, $i + 1, $closing - $i - 1 );
                    $alternatives = array_values( array_filter(
                        array_map( 'trim', explode( ',', $content ) ),
                        static fn( $value ) => $value !== ''
                    ) );

                    if ( count( $alternatives ) > 0 ) {
                        $regex .= '(?:' . implode( '|', array_map(
                            static fn( $value ) => preg_quote( $value, '~' ),
                            $alternatives
                        ) ) . ')';
                        $i = $closing;
                        continue;
                    }
                }

                $regex .= '\\{';
                continue;
            }

            if ( $char === '/' ) {
                $regex .= '/';
                continue;
            }

            $regex .= preg_quote( $char, '~' );
        }

        return preg_match( '~^' . $regex . '$~iu', $string ) === 1;
    }

    private function isExcluded( $relPath, $excludes, $isDir = false ) {
        $filename = basename( $relPath );
        foreach ( $excludes as $ex ) {
            if ( $ex === '' ) continue;
            $ex = trim( $ex );
            if ( $this->matchMask( $ex, $filename ) ) return true;
            if ( $this->matchMask( $ex, $relPath ) ) return true;
            if ( $isDir && substr( $ex, -1 ) === '/' ) {
                $dirPattern = trim( $ex, '/' );
                if ( $this->matchMask( $dirPattern, $filename ) ) return true;
            }
        }
        return false;
    }

    private function getRequestExcludes(): array {
        $savedGlobal = $this->getGlobalExcludesArray();
        $postedGlobal = json_decode( $_POST[ 'globalExcludes' ] ?? 'null', true );
        $profile = json_decode( $_POST[ 'profileExcludes' ] ?? '[]', true );

        $global = is_array( $postedGlobal ) ? $postedGlobal : $savedGlobal;
        $profile = is_array( $profile ) ? $profile : [];

        $excludes = array_merge( $global, $profile, $this->systemExcludes );
        $normalized = [];

        foreach ( $excludes as $exclude ) {
            $exclude = trim( str_replace( '\\', '/', (string)$exclude ) );
            if ( $exclude === '' ) continue;
            $key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $exclude, 'UTF-8' ) : strtolower( $exclude );
            if ( isset( $normalized[ $key ] ) ) continue;
            $normalized[ $key ] = $exclude;
        }

        return array_values( $normalized );
    }

    private function scanDirectories() {
        $pathA = $this->normalizePath( $_POST[ 'pathA' ] );
        $pathB = $this->normalizePath( $_POST[ 'pathB' ] );
        $this->assertPathAllowed( $pathA, 'La Ruta A' );
        $this->assertPathAllowed( $pathB, 'La Ruta B' );

        $excludes = $this->getRequestExcludes();

        if ( !is_dir( $pathA ) ) throw new Exception( "La Ruta A no existe." );

        clearstatcache();

        $filesA = $this->getRecursiveFiles( $pathA, $excludes );
        $filesB = is_dir( $pathB ) ? $this->getRecursiveFiles( $pathB, $excludes ) : [];

        $pairs = $this->matchFileMaps( $filesA, $filesB );

        $result = [];
        foreach ( $pairs as $pair ) {
            $row = $this->buildComparisonRow( $pair, $pathA, $pathB );
            if ( $row !== null ) $result[] = $row;
        }
        echo json_encode( [ 'status' => 'success', 'data' => $result ] );
        exit;
    }

    /**
     * Empareja dos listas de archivos (rutaRelativa => ['mtime','size']) sin perder
     * jamás una entrada por colisión de mayúsculas/minúsculas. Primero empareja por
     * ruta exacta; lo que quede se intenta emparejar por ruta insensible a mayúsculas
     * SOLO si la coincidencia es inequívoca (un único candidato de cada lado). Todo lo
     * que no logre emparejarse de forma segura queda como "solo en A" / "solo en B",
     * nunca se descarta ni se fusiona con otra entrada.
     */
    private function matchFileMaps( array $filesA, array $filesB ): array {
        $remainingA = $filesA;
        $remainingB = $filesB;
        $pairs = [];

        foreach ( $filesA as $rel => $infoA ) {
            if ( array_key_exists( $rel, $remainingB ) ) {
                $pairs[] = [ 'pathA' => $rel, 'pathB' => $rel, 'infoA' => $infoA, 'infoB' => $remainingB[ $rel ] ];
                unset( $remainingA[ $rel ], $remainingB[ $rel ] );
            }
        }

        $ciIndexB = [];
        foreach ( $remainingB as $rel => $info ) {
            $key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $rel, 'UTF-8' ) : strtolower( $rel );
            $ciIndexB[ $key ][] = $rel;
        }

        foreach ( $remainingA as $rel => $infoA ) {
            $key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $rel, 'UTF-8' ) : strtolower( $rel );
            if ( isset( $ciIndexB[ $key ] ) && count( $ciIndexB[ $key ] ) === 1 ) {
                $relB = $ciIndexB[ $key ][ 0 ];
                if ( array_key_exists( $relB, $remainingB ) ) {
                    $pairs[] = [ 'pathA' => $rel, 'pathB' => $relB, 'infoA' => $infoA, 'infoB' => $remainingB[ $relB ] ];
                    unset( $remainingA[ $rel ], $remainingB[ $relB ] );
                }
            }
        }

        foreach ( $remainingA as $rel => $infoA ) {
            $pairs[] = [ 'pathA' => $rel, 'pathB' => null, 'infoA' => $infoA, 'infoB' => null ];
        }
        foreach ( $remainingB as $rel => $infoB ) {
            $pairs[] = [ 'pathA' => null, 'pathB' => $rel, 'infoA' => null, 'infoB' => $infoB ];
        }

        usort( $pairs, static function ( $x, $y ) {
            return strnatcasecmp( $x[ 'pathA' ] ?? $x[ 'pathB' ], $y[ 'pathA' ] ?? $y[ 'pathB' ] );
        } );

        return $pairs;
    }

    private function buildComparisonRow( array $pair, string $pathA, string $pathB ): ?array {
        $relA = $pair[ 'pathA' ];
        $relB = $pair[ 'pathB' ];
        $infoA = $pair[ 'infoA' ];
        $infoB = $pair[ 'infoB' ];
        $inA = $relA !== null;
        $inB = $relB !== null;
        $displayPath = $inA ? $relA : $relB;

        $status = '';
        $statusLabel = '';
        $canDiff = false;
        $nameDiff = false;

        if ( $inA && $inB ) {
            $realPathA = $pathA . '/' . $relA;
            $realPathB = $pathB . '/' . $relB;
            $nameDiff = ( $relA !== $relB );

            if ( $infoA[ 'size' ] !== $infoB[ 'size' ] ) {
                if ( $this->isTextFile( $displayPath ) && $this->textFilesAreIdentical( $realPathA, $realPathB ) ) {
                    $status = 'identical';
                } else {
                    $status = 'diff_size';
                    $statusLabel = '📏 Tam. Diferente';
                    $canDiff = $this->isTextFile( $displayPath );
                }
            } elseif ( abs( $infoA[ 'mtime' ] - $infoB[ 'mtime' ] ) > 2 ) {
                if ( $this->filesBinaryEqual( $realPathA, $realPathB ) ) {
                    $status = 'identical';
                } else {
                    $status = ( $infoA[ 'mtime' ] > $infoB[ 'mtime' ] ) ? 'newer_a' : 'newer_b';
                    $statusLabel = ( $infoA[ 'mtime' ] > $infoB[ 'mtime' ] ) ? '📅 A más reciente' : '📅 B más reciente';
                    $canDiff = $this->isTextFile( $displayPath );
                }
            } else {
                $status = 'identical';
            }

            if ( $status === 'identical' && $nameDiff ) {
                $status = 'diff_name';
                $statusLabel = '🔠 Nombre (Case)';
            }
        } elseif ( $inA ) {
            $status = 'only_a';
            $statusLabel = '➕ Solo en A';
        } else {
            $status = 'only_b';
            $statusLabel = '➕ Solo en B';
        }

        if ( $status === 'identical' ) return null;

        return [
            'path' => $this->utf8Msg( $displayPath ),
            'pathA' => $inA ? $this->utf8Msg( $relA ) : '',
            'pathB' => $inB ? $this->utf8Msg( $relB ) : '',
            'status' => $status,
            'statusLabel' => $statusLabel,
            'canDiff' => $canDiff,
            'pathB_Display' => ( $inB && $nameDiff ) ? $this->utf8Msg( $relB ) : '',
            'sizeA' => $inA ? $this->formatSize( $infoA[ 'size' ] ) : '-',
            'dateA' => $inA ? date( 'Y-m-d H:i', $infoA[ 'mtime' ] ) : '-',
            'sizeB' => $inB ? $this->formatSize( $infoB[ 'size' ] ) : '-',
            'dateB' => $inB ? date( 'Y-m-d H:i', $infoB[ 'mtime' ] ) : '-',
        ];
    }


    /**
     * Prepara un análisis paralelizable. La enumeración se ejecuta una sola vez y
     * cada lote posterior puede procesarse en una petición PHP independiente.
     */
    private function prepareParallelScan() {
        $pathA = $this->normalizePath( $_POST[ 'pathA' ] ?? '' );
        $pathB = $this->normalizePath( $_POST[ 'pathB' ] ?? '' );
        $this->assertPathAllowed( $pathA, 'La Ruta A' );
        $this->assertPathAllowed( $pathB, 'La Ruta B' );

        if ( !is_dir( $pathA ) ) throw new Exception( "La Ruta A no existe." );

        $excludes = $this->getRequestExcludes();

        clearstatcache();
        $filesA = $this->getRecursiveFiles( $pathA, $excludes );
        $filesB = is_dir( $pathB ) ? $this->getRecursiveFiles( $pathB, $excludes ) : [];

        $pairs = $this->matchFileMaps( $filesA, $filesB );

        $jobDir = CONFIG_DIR . '/_scan_jobs';
        if ( !is_dir( $jobDir ) && !mkdir( $jobDir, 0777, true ) && !is_dir( $jobDir ) ) {
            throw new Exception( 'No se pudo crear el directorio temporal de análisis.' );
        }
        $this->cleanupExpiredScanJobs( $jobDir );

        $jobId = bin2hex( random_bytes( 16 ) );
        $jobFile = $jobDir . '/' . $jobId . '.json';
        $payload = [
            'createdAt' => time(),
            'pathA' => $pathA,
            'pathB' => $pathB,
            'pairs' => $pairs,
        ];

        $encoded = json_encode( $payload, JSON_UNESCAPED_SLASHES );
        if ( $encoded === false || file_put_contents( $jobFile, $encoded, LOCK_EX ) === false ) {
            throw new Exception( 'No se pudo preparar el trabajo de análisis.' );
        }

        echo json_encode( [
            'status' => 'success',
            'jobId' => $jobId,
            'total' => count( $pairs ),
            'filesA' => count( $filesA ),
            'filesB' => count( $filesB ),
        ] );
        exit;
    }

    private function processParallelScanBatch() {
        $jobId = preg_replace( '/[^a-f0-9]/', '', strtolower( $_POST[ 'jobId' ] ?? '' ) );
        $offset = max( 0, intval( $_POST[ 'offset' ] ?? 0 ) );
        $limit = min( 250, max( 1, intval( $_POST[ 'limit' ] ?? 50 ) ) );
        $job = $this->loadParallelScanJob( $jobId );

        $pairs = array_slice( $job[ 'pairs' ], $offset, $limit );
        $result = [];
        foreach ( $pairs as $pair ) {
            $row = $this->buildComparisonRow( $pair, $job[ 'pathA' ], $job[ 'pathB' ] );
            if ( $row !== null )$result[] = $row;
        }

        echo json_encode( [
            'status' => 'success',
            'data' => $result,
            'processed' => count( $pairs ),
            'offset' => $offset,
            'nextOffset' => $offset + count( $pairs ),
            'done' => ( $offset + count( $pairs ) ) >= count( $job[ 'pairs' ] ),
        ] );
        exit;
    }

    private function finishParallelScan() {
        $jobId = preg_replace( '/[^a-f0-9]/', '', strtolower( $_POST[ 'jobId' ] ?? '' ) );
        if ( $jobId !== '' )@unlink( CONFIG_DIR . '/_scan_jobs/' . $jobId . '.json' );
        echo json_encode( [ 'status' => 'success' ] );
        exit;
    }

    private function loadParallelScanJob( $jobId ) {
        if ( strlen( $jobId ) !== 32 ) throw new Exception( 'Identificador de análisis inválido.' );
        $file = CONFIG_DIR . '/_scan_jobs/' . $jobId . '.json';
        if ( !is_file( $file ) ) throw new Exception( 'El trabajo de análisis expiró o no existe.' );
        $job = json_decode( file_get_contents( $file ), true );
        if ( !is_array( $job ) || !isset( $job[ 'pairs' ], $job[ 'pathA' ], $job[ 'pathB' ] ) ) {
            throw new Exception( 'Trabajo de análisis corrupto.' );
        }
        return $job;
    }

    private function cleanupExpiredScanJobs( $jobDir ) {
        $expiration = time() - 3600;
        foreach ( glob( $jobDir . '/*.json' ) ? : [] as $file ) {
            if ( @filemtime( $file ) < $expiration )@unlink( $file );
        }
    }

    // --- DIFF GENERATOR ---
    /**
     * Genera una comparación lado a lado usando las rutas relativas exactas
     * obtenidas durante el análisis. No depende de is_readable() ni realpath().
     */
    private function getDiff() {
        $baseDirA = $this->normalizePath($_POST['pathA'] ?? '');
        $baseDirB = $this->normalizePath($_POST['pathB'] ?? '');
        $relPathA = $this->normalizeRelativePath($_POST['fileA'] ?? $_POST['file'] ?? '');
        $relPathB = $this->normalizeRelativePath($_POST['fileB'] ?? $_POST['file'] ?? '');

        if ($baseDirA === '' || $baseDirB === '' || $relPathA === '' || $relPathB === '') {
            throw new Exception('Faltan rutas para generar la comparación.');
        }
        $this->assertPathAllowed($baseDirA, 'La Ruta A');
        $this->assertPathAllowed($baseDirB, 'La Ruta B');

        $fullPathA = $this->joinPath($baseDirA, $relPathA);
        $fullPathB = $this->joinPath($baseDirB, $relPathB);

        if (!is_file($fullPathA)) {
            throw new Exception("El archivo de A ya no existe: {$relPathA}");
        }
        if (!is_file($fullPathB)) {
            throw new Exception("El archivo de B ya no existe: {$relPathB}");
        }

        $sizeA = @filesize($fullPathA);
        $sizeB = @filesize($fullPathB);
        if ($sizeA === false || $sizeB === false) {
            throw new Exception('No se pudo obtener el tamaño actual de los archivos.');
        }

        $maxDiffBytes = 2 * 1024 * 1024;
        if ($sizeA > $maxDiffBytes || $sizeB > $maxDiffBytes) {
            throw new Exception('El archivo excede el límite de 2 MB para el análisis de diferencias.');
        }

        $linesA = $this->readTextFileLines($fullPathA, 'A');
        $linesB = $this->readTextFileLines($fullPathB, 'B');
        $html = $this->buildSideBySideDiff($linesA, $linesB, $relPathA, $relPathB);

        $this->sendJson([
            'status' => 'success',
            'html' => $html,
            'fileA' => $this->utf8Msg($relPathA),
            'fileB' => $this->utf8Msg($relPathB),
            'linesA' => count($linesA),
            'linesB' => count($linesB),
            'bytesA' => $sizeA,
            'bytesB' => $sizeB,
        ]);
    }

    private function normalizeRelativePath($path) {
        $path = str_replace('\\', '/', trim((string)$path));
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') continue;
            if ($segment === '..') throw new Exception('Ruta relativa inválida.');
            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    private function joinPath($base, $relative) {
        return rtrim(str_replace('\\', '/', $base), '/') . '/' . ltrim($relative, '/');
    }

    /**
     * Abre el archivo directamente. fopen() es la prueba real de acceso;
     * evita falsos negativos de is_readable() en recursos compartidos o ACL.
     */
    private function readTextFileLines($fullPath, $side) {
        clearstatcache(true, $fullPath);
        $handle = @fopen($fullPath, 'rb');
        if ($handle === false) {
            $lastError = error_get_last();
            $detail = $lastError['message'] ?? 'acceso rechazado por el sistema operativo';
            throw new Exception("No se pudo abrir el archivo {$side}: {$detail}");
        }

        $lines = [];
        try {
            while (($line = fgets($handle)) !== false) {
                $lines[] = rtrim($line, "\r\n");
            }

            if (!feof($handle)) {
                throw new Exception("Error durante la lectura del archivo {$side}.");
            }
        } finally {
            fclose($handle);
        }

        return $lines;
    }

    private function buildSideBySideDiff($linesA, $linesB, $relPathA, $relPathB) {
        $max = max(count($linesA), count($linesB));
        $titleA = htmlspecialchars($this->utf8Msg($relPathA), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $titleB = htmlspecialchars($this->utf8Msg($relPathB), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = '<table class="diff-table"><thead><tr>';
        $html .= '<th title="' . $titleA . '">Origen (A): ' . $titleA . '</th>';
        $html .= '<th title="' . $titleB . '">Destino (B): ' . $titleB . '</th>';
        $html .= '</tr></thead><tbody>';

        if ($max === 0) {
            return $html . '<tr class="diff-equal"><td colspan="2" style="padding:20px;text-align:center;">Ambos archivos están vacíos.</td></tr></tbody></table>';
        }

        for ($i = 0; $i < $max; $i++) {
            $lineA = array_key_exists($i, $linesA) ? $linesA[$i] : null;
            $lineB = array_key_exists($i, $linesB) ? $linesB[$i] : null;
            $lineNumber = $i + 1;

            if ($lineA !== null && $lineB !== null && $lineA === $lineB) {
                $escaped = htmlspecialchars($this->utf8Msg($lineA), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $html .= '<tr class="diff-equal">';
                $html .= '<td class="no-change"><span class="line-num">' . $lineNumber . '</span><pre>' . $escaped . '</pre></td>';
                $html .= '<td class="no-change"><span class="line-num">' . $lineNumber . '</span><pre>' . $escaped . '</pre></td>';
                $html .= '</tr>';
                continue;
            }

            $classA = 'diff-del';
            $classB = 'diff-add';
            $contentA = '';
            $contentB = '';
            $numA = $lineA === null ? '' : (string)$lineNumber;
            $numB = $lineB === null ? '' : (string)$lineNumber;

            if ($lineA === null) {
                $contentB = '<span class="diff-add-text">' . htmlspecialchars($this->utf8Msg($lineB), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
            } elseif ($lineB === null) {
                $contentA = '<span class="diff-del-text">' . htmlspecialchars($this->utf8Msg($lineA), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
            } else {
                $inline = $this->calculateInlineDiff($this->utf8Msg($lineA), $this->utf8Msg($lineB));
                $contentA = $inline['a'];
                $contentB = $inline['b'];
                $classA = 'diff-mod';
                $classB = 'diff-mod';
            }

            $html .= '<tr class="diff-changed">';
            $html .= '<td class="' . $classA . '"><span class="line-num">' . $numA . '</span><pre>' . $contentA . '</pre></td>';
            $html .= '<td class="' . $classB . '"><span class="line-num">' . $numB . '</span><pre>' . $contentB . '</pre></td>';
            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }

    private function calculateInlineDiff($strA, $strB) {
        $lenA = strlen($strA);
        $lenB = strlen($strB);
        $start = 0;
        $limit = min($lenA, $lenB);

        while ($start < $limit && $strA[$start] === $strB[$start]) {
            $start++;
        }

        $endA = $lenA - 1;
        $endB = $lenB - 1;
        while ($endA >= $start && $endB >= $start && $strA[$endA] === $strB[$endB]) {
            $endA--;
            $endB--;
        }

        $prefixA = substr($strA, 0, $start);
        $prefixB = substr($strB, 0, $start);
        $suffixA = $endA + 1 < $lenA ? substr($strA, $endA + 1) : '';
        $suffixB = $endB + 1 < $lenB ? substr($strB, $endB + 1) : '';
        $changedA = $endA >= $start ? substr($strA, $start, $endA - $start + 1) : '';
        $changedB = $endB >= $start ? substr($strB, $start, $endB - $start + 1) : '';

        $htmlA = htmlspecialchars($prefixA, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($changedA !== '') {
            $htmlA .= '<span class="diff-del-text">' . htmlspecialchars($changedA, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        }
        $htmlA .= htmlspecialchars($suffixA, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $htmlB = htmlspecialchars($prefixB, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($changedB !== '') {
            $htmlB .= '<span class="diff-add-text">' . htmlspecialchars($changedB, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        }
        $htmlB .= htmlspecialchars($suffixB, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return ['a' => $htmlA, 'b' => $htmlB];
    }

    // --- BACKUP MANAGER ---
    private function listBackups() {
        $target = strtoupper( trim( (string)( $_POST[ 'target' ] ?? '' ) ) );
        if ( !in_array( $target, [ 'A', 'B' ], true ) ) throw new Exception( 'Destino de respaldos inválido.' );

        $pathA = $this->normalizePath( $_POST[ 'pathA' ] ?? '' );
        $pathB = $this->normalizePath( $_POST[ 'pathB' ] ?? '' );

        $root = ( $target === 'A' ) ? $pathA : $pathB;
        $this->assertPathAllowed( $root, "La Ruta {$target}" );
        $backupRoot = $root . '/RESPALDO';

        if ( !is_dir( $backupRoot ) ) {
            echo json_encode( [ 'status' => 'success', 'data' => [] ] );
            exit;
        }

        $files = $this->getRecursiveFiles( $backupRoot, [] );
        $backups = [];

        foreach ( $files as $relPath => $info ) {
            if ( preg_match( '/^(.+)\.(\d{8}_\d{6})(?:_\d{2,4})?\.bak$/', $relPath, $matches ) ) {
                $tsStr = $matches[ 2 ];
                $dateObj = DateTime::createFromFormat( 'Ymd_His', $tsStr );
                $dateFmt = $dateObj ? $dateObj->format( 'Y-m-d H:i:s' ) : $tsStr;

                $backups[] = [
                    'backupFile' => $this->utf8Msg( $relPath ),
                    'originalFile' => $this->utf8Msg( $matches[ 1 ] ),
                    'date' => $dateFmt,
                    'ts' => $tsStr,
                    'size' => $this->formatSize( $info[ 'size' ] ),
                ];
            }
        }

        usort( $backups, function ( $a, $b ) {
            return strcmp( $b[ 'ts' ], $a[ 'ts' ] );
        } );
        echo json_encode( [ 'status' => 'success', 'data' => $backups, 'target' => $target ] );
        exit;
    }

    private function restoreBackup() {
        $target = strtoupper(trim((string)($_POST['target'] ?? '')));
        if (!in_array($target, ['A', 'B'], true)) throw new Exception('Destino de restauración inválido.');

        $pathA = $this->normalizePath($_POST['pathA'] ?? '');
        $pathB = $this->normalizePath($_POST['pathB'] ?? '');
        $backupRelFile = $this->normalizeRelativePath($_POST['file'] ?? '');
        if ($backupRelFile === '') throw new Exception('No se indicó el respaldo a restaurar.');

        $root = $target === 'A' ? $pathA : $pathB;
        $this->assertPathAllowed($root, "La Ruta {$target}");
        if ($root === '' || !is_dir($root)) throw new Exception("La Ruta {$target} no existe.");

        $source = $this->joinPath($root . '/RESPALDO', $backupRelFile);
        $destRelFile = preg_replace('/\.\d{8}_\d{6}(?:_\d{2,4})?\.bak$/', '', $backupRelFile);
        if (!$destRelFile || $destRelFile === $backupRelFile) throw new Exception('Nombre de respaldo inválido.');
        $destRelFile = $this->normalizeRelativePath($destRelFile);
        $dest = $this->joinPath($root, $destRelFile);

        if (!is_file($source)) throw new Exception('El respaldo ya no existe.');
        if (is_link($source)) throw new Exception('No se restauran enlaces simbólicos.');

        // Si ya existe un destino, se conserva antes de restaurar el respaldo.
        if (is_file($dest)) {
            $this->createVerifiedBackup($dest, $root, $destRelFile);
        }

        $copyInfo = $this->atomicVerifiedCopy($source, $dest);
        $this->sendJson([
            'status' => 'success',
            'message' => "Restaurado en Ruta {$target}: {$destRelFile}",
            'bytes' => $copyInfo['bytes'],
            'sha256' => $copyInfo['sha256'],
        ]);
    }

    private function cleanupBackups() {
        $target = strtoupper(trim((string)($_POST['target'] ?? '')));
        if (!in_array($target, ['A', 'B'], true)) throw new Exception('Destino de respaldos inválido.');

        $pathA = $this->normalizePath($_POST['pathA'] ?? '');
        $pathB = $this->normalizePath($_POST['pathB'] ?? '');
        $days = max(0, min(36500, intval($_POST['days'] ?? 14)));
        $root = $target === 'A' ? $pathA : $pathB;
        $this->assertPathAllowed($root, "La Ruta {$target}");
        $backupRoot = $root . '/RESPALDO';

        if (!is_dir($backupRoot)) throw new Exception("No existe carpeta de respaldos en {$target}.");

        $limitTime = time() - ($days * 86400);
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($backupRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isLink()) continue;
            if ($file->isDir()) {
                if ($this->isDirEmpty($file->getPathname())) @rmdir($file->getPathname());
                continue;
            }

            if (preg_match('/\.(\d{8}_\d{6})(?:_\d{2,4})?\.bak$/', $file->getFilename(), $matches)) {
                $dateObj = DateTime::createFromFormat('Ymd_His', $matches[1]);
                if ($dateObj && $dateObj->getTimestamp() < $limitTime && @unlink($file->getPathname())) $count++;
            }
        }

        $this->sendJson(['status' => 'success', 'message' => "Se eliminaron {$count} archivos en {$target} mayores a {$days} días."]);
    }

    // --- UTILIDADES ---
    private function isDirEmpty($dir) {
        if (!is_readable($dir)) return false;
        $items = @scandir($dir);
        return is_array($items) && count($items) === 2;
    }

    private function isTextFile($path) {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, $this->textExtensions, true);
    }

    private function textFilesAreIdentical($pathA, $pathB) {
        $sizeA = @filesize($pathA);
        $sizeB = @filesize($pathB);
        if ($sizeA === false || $sizeB === false || $sizeA > 2 * 1024 * 1024 || $sizeB > 2 * 1024 * 1024) return false;

        $cA = @file_get_contents($pathA);
        $cB = @file_get_contents($pathB);
        if ($cA === false || $cB === false) return false;

        $cA = str_replace(["\r\n", "\r"], "\n", trim($cA));
        $cB = str_replace(["\r\n", "\r"], "\n", trim($cB));
        return $cA === $cB;
    }

    private function filesBinaryEqual($pathA, $pathB) {
        $sizeA = @filesize($pathA);
        $sizeB = @filesize($pathB);
        if ($sizeA === false || $sizeB === false || $sizeA !== $sizeB) return false;

        $fpA = @fopen($pathA, 'rb');
        $fpB = @fopen($pathB, 'rb');
        if ($fpA === false || $fpB === false) {
            if (is_resource($fpA)) fclose($fpA);
            if (is_resource($fpB)) fclose($fpB);
            return false;
        }

        $same = true;
        try {
            while (true) {
                $bufA = fread($fpA, 1024 * 1024);
                $bufB = fread($fpB, 1024 * 1024);
                if ($bufA === false || $bufB === false || $bufA !== $bufB) {
                    $same = false;
                    break;
                }
                if ($bufA === '') break;
            }
        } finally {
            fclose($fpA);
            fclose($fpB);
        }
        return $same;
    }

    private function getRecursiveFiles($root, $excludes) {
        $files = [];
        $root = $this->normalizePath($root);
        if ($root === '' || !is_dir($root)) return $files;

        try {
            $dirIter = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
            $filterIter = new RecursiveCallbackFilterIterator($dirIter, function ($current) use ($root, $excludes) {
                // Nunca seguir enlaces simbólicos: evita ciclos y salidas fuera del árbol esperado.
                if ($current->isLink()) return false;
                $relativePath = str_replace('\\', '/', substr($current->getPathname(), strlen($root) + 1));
                return !$this->isExcluded($relativePath, $excludes, $current->isDir());
            });
            $iterator = new RecursiveIteratorIterator($filterIter, RecursiveIteratorIterator::SELF_FIRST);
            $iterator->setMaxDepth(50);
        } catch (Throwable $e) {
            return $files;
        }

        foreach ($iterator as $file) {
            try {
                if ($file->isLink() || $file->isDir() || !$file->isFile()) continue;
                $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                $files[$relativePath] = ['mtime' => $file->getMTime(), 'size' => $file->getSize()];
            } catch (Throwable $e) {
                // Un archivo puede desaparecer durante el análisis. Se omite sin abortar todo el árbol.
                continue;
            }
        }
        return $files;
    }

    private function ensureDirectory($dir): void {
        if (is_dir($dir)) return;
        if (!@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new Exception("No se pudo crear el directorio: {$dir}");
        }
    }

    private function pathsReferToSameFile($source, $dest): bool {
        $realSource = @realpath($source);
        $realDest = @realpath($dest);
        if ($realSource !== false && $realDest !== false) {
            if (DIRECTORY_SEPARATOR === '\\') return strcasecmp($realSource, $realDest) === 0;
            return $realSource === $realDest;
        }

        $a = $this->normalizePath($source);
        $b = $this->normalizePath($dest);
        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($a, $b) === 0 : $a === $b;
    }

    private function makeBackupPath($destRoot, $relativePath): string {
        $relativePath = $this->normalizeRelativePath($relativePath);
        $backupRoot = $this->normalizePath($destRoot) . '/RESPALDO';
        $backupRelDir = dirname($relativePath) === '.' ? '' : dirname($relativePath);
        $targetDir = $backupRoot . ($backupRelDir !== '' ? '/' . $backupRelDir : '');
        $this->ensureDirectory($targetDir);

        $base = basename($relativePath) . '.' . date('Ymd_His');
        $candidate = $targetDir . '/' . $base . '.bak';
        $n = 1;
        while (file_exists($candidate) && $n <= 9999) {
            $candidate = $targetDir . '/' . $base . '_' . str_pad((string)$n, 2, '0', STR_PAD_LEFT) . '.bak';
            $n++;
        }
        if (file_exists($candidate)) throw new Exception('No se pudo generar un nombre único para el respaldo.');
        return $candidate;
    }

    private function createVerifiedBackup($source, $destRoot, $relativePath): string {
        if (!is_file($source)) return '';
        $backupPath = $this->makeBackupPath($destRoot, $relativePath);
        $this->atomicVerifiedCopy($source, $backupPath, false);
        return $backupPath;
    }

    private function atomicVerifiedCopy($source, $dest, $preserveMtime = true): array {
        clearstatcache(true, $source);
        if (!is_file($source)) throw new Exception("El archivo origen no existe: {$source}");
        if (is_link($source)) throw new Exception('No se permite copiar un enlace simbólico.');
        if ($this->pathsReferToSameFile($source, $dest)) throw new Exception('Origen y destino apuntan al mismo archivo; la operación fue cancelada para evitar corrupción.');

        $destDir = dirname($dest);
        $this->ensureDirectory($destDir);

        $lockPath = $dest . '.syncmaster.lock';
        $lock = @fopen($lockPath, 'c+b');
        if ($lock === false) throw new Exception("No se pudo bloquear el destino: {$dest}");
        if (!@flock($lock, LOCK_EX)) {
            fclose($lock);
            throw new Exception("No se pudo obtener bloqueo exclusivo sobre: {$dest}");
        }

        $src = null;
        $tmp = null;
        $tmpPath = '';
        try {
            $src = @fopen($source, 'rb');
            if ($src === false) throw new Exception("No se pudo abrir el origen: {$source}");
            if (!@flock($src, LOCK_SH)) throw new Exception("No se pudo bloquear el origen para lectura: {$source}");

            $srcStatBefore = fstat($src);
            if (!is_array($srcStatBefore)) throw new Exception('No se pudo leer el estado del archivo origen.');

            $tmpPath = $destDir . '/.' . basename($dest) . '.sync-' . bin2hex(random_bytes(8)) . '.tmp';
            $tmp = @fopen($tmpPath, 'xb');
            if ($tmp === false) throw new Exception("No se pudo crear el archivo temporal en: {$destDir}");

            $hashSource = hash_init('sha256');
            $hashTemp = hash_init('sha256');
            $bytes = 0;

            while (!feof($src)) {
                $chunk = fread($src, 1024 * 1024);
                if ($chunk === false) throw new Exception('Falló la lectura del archivo origen.');
                if ($chunk === '') break;

                hash_update($hashSource, $chunk);
                $length = strlen($chunk);
                $written = 0;
                while ($written < $length) {
                    $n = fwrite($tmp, substr($chunk, $written));
                    if ($n === false || $n === 0) throw new Exception('Falló la escritura del archivo temporal.');
                    hash_update($hashTemp, substr($chunk, $written, $n));
                    $written += $n;
                    $bytes += $n;
                }
            }

            if (!fflush($tmp)) throw new Exception('No se pudo vaciar el búfer de escritura al disco.');
            $srcStatAfter = fstat($src);
            if (!is_array($srcStatAfter)) throw new Exception('No se pudo validar el estado final del origen.');
            if (($srcStatBefore['size'] ?? -1) !== ($srcStatAfter['size'] ?? -2) || ($srcStatBefore['mtime'] ?? -1) !== ($srcStatAfter['mtime'] ?? -2)) {
                throw new Exception('El archivo origen cambió durante la copia; se canceló para evitar mezclar versiones.');
            }

            $sourceHash = hash_final($hashSource);
            $tempHash = hash_final($hashTemp);
            if ($sourceHash !== $tempHash || $bytes !== (int)($srcStatBefore['size'] ?? -1)) {
                throw new Exception('La verificación SHA-256 de la copia falló. El destino no fue modificado.');
            }

            fclose($tmp);
            $tmp = null;
            @flock($src, LOCK_UN);
            fclose($src);
            $src = null;

            $rollback = '';
            if (!@rename($tmpPath, $dest)) {
                // Compatibilidad con Windows: si no permite reemplazar un archivo existente,
                // se aparta el destino y se revierte si el segundo rename falla.
                if (file_exists($dest)) {
                    $rollback = $destDir . '/.' . basename($dest) . '.rollback-' . bin2hex(random_bytes(6));
                    if (!@rename($dest, $rollback)) throw new Exception('No se pudo preparar el reemplazo seguro del destino.');
                }
                if (!@rename($tmpPath, $dest)) {
                    if ($rollback !== '' && file_exists($rollback)) @rename($rollback, $dest);
                    throw new Exception('No se pudo confirmar el reemplazo atómico del archivo destino.');
                }
                if ($rollback !== '' && file_exists($rollback)) @unlink($rollback);
            }
            $tmpPath = '';

            if ($preserveMtime) {
                $mtime = @filemtime($source);
                if ($mtime !== false) @touch($dest, $mtime);
            }
            clearstatcache(true, $dest);

            $destSize = @filesize($dest);
            $destHash = @hash_file('sha256', $dest);
            if ($destSize !== $bytes || $destHash !== $sourceHash) {
                throw new Exception('El archivo destino no coincide con el origen después del reemplazo.');
            }

            return ['bytes' => $bytes, 'sha256' => $sourceHash];
        } finally {
            if (is_resource($tmp)) fclose($tmp);
            if (is_resource($src)) {
                @flock($src, LOCK_UN);
                fclose($src);
            }
            if ($tmpPath !== '' && file_exists($tmpPath)) @unlink($tmpPath);
            @flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($lockPath);
        }
    }

    private function copyFile() {
        $direction = strtolower(trim((string)($_POST['direction'] ?? '')));
        if (!in_array($direction, ['a_to_b', 'b_to_a'], true)) throw new Exception('Dirección de copia inválida.');

        $baseA = $this->normalizePath($_POST['pathA'] ?? '');
        $baseB = $this->normalizePath($_POST['pathB'] ?? '');
        if ($baseA === '' || $baseB === '') throw new Exception('Faltan las rutas A o B.');
        $this->assertPathAllowed($baseA, 'La Ruta A');
        $this->assertPathAllowed($baseB, 'La Ruta B');
        if (!is_dir($baseA)) throw new Exception('La Ruta A no existe.');
        if (!is_dir($baseB)) throw new Exception('La Ruta B no existe.');

        $fallback = $_POST['file'] ?? '';
        $relPathA = $this->normalizeRelativePath($_POST['fileA'] ?? $fallback);
        $relPathB = $this->normalizeRelativePath($_POST['fileB'] ?? $fallback);
        if ($relPathA === '' && $relPathB === '') throw new Exception('No se indicó el archivo a copiar.');

        if ($direction === 'a_to_b') {
            $sourceRel = $relPathA !== '' ? $relPathA : $relPathB;
            $destRel = $sourceRel;
            // Si B tiene el mismo archivo bajo otro nombre (solo mayúsculas/minúsculas
            // distintas), hay que retirarlo tras la copia para no dejar dos copias vivas.
            $staleDestRel = ($relPathB !== '' && $relPathB !== $destRel) ? $relPathB : null;
            $source = $this->joinPath($baseA, $sourceRel);
            $dest = $this->joinPath($baseB, $destRel);
            $destRoot = $baseB;
        } else {
            $sourceRel = $relPathB !== '' ? $relPathB : $relPathA;
            $destRel = $sourceRel;
            $staleDestRel = ($relPathA !== '' && $relPathA !== $destRel) ? $relPathA : null;
            $source = $this->joinPath($baseB, $sourceRel);
            $dest = $this->joinPath($baseA, $destRel);
            $destRoot = $baseA;
        }

        if (!is_file($source)) throw new Exception("El origen ya no existe: {$sourceRel}");
        if (is_link($source)) throw new Exception('No se copian enlaces simbólicos.');
        if ($this->pathsReferToSameFile($source, $dest)) throw new Exception('Origen y destino son el mismo archivo; no se realizó ninguna escritura.');

        $backupPath = '';
        if (is_file($dest)) {
            $backupPath = $this->createVerifiedBackup($dest, $destRoot, $destRel);
        }

        try {
            $copyInfo = $this->atomicVerifiedCopy($source, $dest);
        } catch (Throwable $e) {
            throw new Exception(($backupPath !== '' ? 'El respaldo quedó intacto. ' : '') . $e->getMessage(), 0, $e);
        }

        // La copia principal ya se confirmó; ahora se retira de forma segura el
        // archivo con el nombre viejo (respaldándolo primero) para que no quede
        // duplicado junto al recién copiado.
        $staleCaseCleaned = false;
        if ($staleDestRel !== null) {
            $staleDest = $this->joinPath($destRoot, $staleDestRel);
            if (is_file($staleDest) && !is_link($staleDest) && !$this->pathsReferToSameFile($staleDest, $dest)) {
                try {
                    $this->createVerifiedBackup($staleDest, $destRoot, $staleDestRel);
                    @unlink($staleDest);
                    $staleCaseCleaned = true;
                } catch (Throwable $e) {
                    // No se aborta la respuesta: la copia principal ya es válida y verificada.
                    // El archivo con el nombre viejo queda intacto para revisión manual.
                }
            }
        }

        $this->sendJson([
            'status' => 'success',
            'message' => 'OK',
            'file' => $this->utf8Msg($destRel),
            'bytes' => $copyInfo['bytes'],
            'sha256' => $copyInfo['sha256'],
            'backupCreated' => $backupPath !== '',
            'staleCaseCleaned' => $staleCaseCleaned,
        ]);
    }

    private function sanitizeProfileName($name): string {
        return preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$name) ?? '';
    }

    private function atomicWriteJson($file, $data): void {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) throw new Exception('No se pudo serializar la configuración.');
        $tmp = $file . '.tmp-' . bin2hex(random_bytes(5));
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) throw new Exception('No se pudo escribir la configuración temporal.');
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new Exception('No se pudo confirmar la configuración.');
        }
    }

    private function saveProfile() {
        $name = $this->sanitizeProfileName($_POST['name'] ?? '');
        if ($name === '') throw new Exception('Nombre inválido.');
        $profileExcludes = json_decode($_POST['profileExcludes'] ?? '[]', true);
        if (!is_array($profileExcludes)) $profileExcludes = [];
        $this->atomicWriteJson(CONFIG_DIR . "/{$name}.json", [
            'pathA' => (string)($_POST['pathA'] ?? ''),
            'pathB' => (string)($_POST['pathB'] ?? ''),
            'profileExcludes' => array_values($profileExcludes),
        ]);
        $this->sendJson(['status' => 'success']);
    }

    private function saveSelection() {
        $name = $this->sanitizeProfileName($_POST['name'] ?? '');
        if ($name === '') throw new Exception('Nombre de perfil inválido.');
        $selected = $_POST['selectedFiles'] ?? [];
        if (!is_array($selected)) $selected = [];
        $this->atomicWriteJson(CONFIG_DIR . "/{$name}.sel.json", array_values($selected));
        $this->sendJson(['status' => 'success']);
    }

    private function loadProfile() {
        $name = $this->sanitizeProfileName($_POST['name'] ?? '');
        if ($name === '') throw new Exception('Nombre de perfil inválido.');
        $file = CONFIG_DIR . "/{$name}.json";
        if (!is_file($file)) throw new Exception('El perfil no existe.');
        $data = json_decode((string)@file_get_contents($file), true);
        if (!is_array($data)) throw new Exception('El perfil está corrupto.');
        $selFile = CONFIG_DIR . "/{$name}.sel.json";
        $selection = is_file($selFile) ? json_decode((string)@file_get_contents($selFile), true) : [];
        $data['selectedFiles'] = is_array($selection) ? $selection : [];
        $this->sendJson(['status' => 'success', 'data' => $data]);
    }

    private function deleteProfile() {
        $name = $this->sanitizeProfileName($_POST['name'] ?? '');
        if ($name === '') throw new Exception('Nombre de perfil inválido.');
        @unlink(CONFIG_DIR . "/{$name}.json");
        @unlink(CONFIG_DIR . "/{$name}.sel.json");
        $this->sendJson(['status' => 'success']);
    }

    private function listProfiles() {
        $files = glob(CONFIG_DIR . '/*.json') ?: [];
        $configs = [];
        foreach ($files as $f) {
            $base = basename($f, '.json');
            if (strpos($base, '.sel') === false && $base !== 'global_excludes') $configs[] = $base;
        }
        natcasesort($configs);
        $this->sendJson(['status' => 'success', 'data' => array_values($configs)]);
    }

    private function getGlobalExcludesArray() {
        if (!is_file(GLOBAL_EXCLUDES_FILE)) return [];
        $data = json_decode((string)@file_get_contents(GLOBAL_EXCLUDES_FILE), true);
        return is_array($data) ? array_values($data) : [];
    }

    private function saveGlobalExcludes() {
        $data = json_decode($_POST['excludes'] ?? '[]', true);
        if (!is_array($data)) $data = [];
        $this->atomicWriteJson(GLOBAL_EXCLUDES_FILE, array_values($data));
        $this->sendJson(['status' => 'success']);
    }

    private function loadGlobalExcludes() {
        $this->sendJson(['status' => 'success', 'data' => $this->getGlobalExcludesArray()]);
    }

    private function formatSize( $bytes ) {
        $units = [ 'B', 'KB', 'MB', 'GB' ];
        $bytes = max( $bytes, 0 );
        $pow = floor( ( $bytes ? log( $bytes ) : 0 ) / log( 1024 ) );
        $pow = min( $pow, count( $units ) - 1 );
        return round( $bytes / pow( 1024, $pow ), 2 ) . ' ' . $units[ $pow ];
    }
}

if ( $_SERVER[ 'REQUEST_METHOD' ] === 'POST' ) {
    $tool = new FileSystemTool();
    $tool->handleRequest();
    exit;
}

// GET: exige configuración inicial y, luego, sesión autenticada antes de servir la app.
if ( !FileSystemTool::isAuthConfigured() ) {
    FileSystemTool::renderSetupPage();
    exit;
}
if ( empty( $_SESSION[ 'sm_auth' ] ) ) {
    FileSystemTool::renderLoginPage();
    exit;
}
if ( empty( $_SESSION[ 'csrf' ] ) ) {
    $_SESSION[ 'csrf' ] = bin2hex( random_bytes( 32 ) );
}
$GLOBALS[ 'CSRF_TOKEN' ] = $_SESSION[ 'csrf' ];
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="dark">
<title>SyncMaster v4.5 - Monitor en Vivo (Optimo)</title>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
:root {
	/* Color: superficies */
	--bg: #17181a;
	--panel: #1e1f22;
	--surface: #232529;
	--surface-hover: #2a2d31;
	--surface-2: #2c2f34;
	--border: #34373c;
	--border-strong: #454951;

	/* Color: texto */
	--text: #dcdee1;
	--text-muted: #9aa0a6;
	--text-dim: #6c7178;

	/* Color: marca y estado */
	--accent: #0969da;
	--accent-hover: #2681e6;
	--accent-soft: rgba(9, 105, 218, .16);
	--warn: #d68910;
	--warn-soft: rgba(214, 137, 16, .16);
	--danger: #c0392b;
	--danger-hover: #d9483a;
	--danger-soft: rgba(192, 57, 43, .16);
	--success: #4ec9b0;
	--success-soft: rgba(78, 201, 176, .14);

	/* Espaciado */
	--space-1: 4px;
	--space-2: 8px;
	--space-3: 12px;
	--space-4: 16px;
	--space-5: 24px;
	--space-6: 32px;

	/* Forma */
	--radius-sm: 4px;
	--radius-md: 8px;
	--radius-lg: 12px;
	--radius-pill: 999px;

	/* Elevación */
	--shadow-sm: 0 1px 2px rgba(0,0,0,.35);
	--shadow-md: 0 8px 24px rgba(0,0,0,.35);
	--shadow-lg: 0 24px 64px rgba(0,0,0,.55);

	/* Tipografía */
	--font-sans: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
	--font-mono: "SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace;

	--transition: .16s ease;
}

/* --- BASE --- */
*, *::before, *::after {
	box-sizing: border-box;
}
html {
	color-scheme: dark;
}
body {
	margin: 0;
	font-family: var(--font-sans);
	background: linear-gradient(180deg, #1a1b1e 0%, #151618 100%);
	color: var(--text);
	height: 100vh;
	display: flex;
	flex-direction: column;
	font-size: 13px;
	line-height: 1.45;
	-webkit-font-smoothing: antialiased;
}
h1, h2, h3 {
	font-family: var(--font-sans);
	color: #fff;
}
::selection {
	background: var(--accent-soft);
	color: #fff;
}
.sr-only {
	position: absolute;
	width: 1px;
	height: 1px;
	padding: 0;
	margin: -1px;
	overflow: hidden;
	clip: rect(0,0,0,0);
	white-space: nowrap;
	border: 0;
}
/* Scrollbars */
* {
	scrollbar-width: thin;
	scrollbar-color: var(--border-strong) transparent;
}
*::-webkit-scrollbar {
	width: 10px;
	height: 10px;
}
*::-webkit-scrollbar-track {
	background: transparent;
}
*::-webkit-scrollbar-thumb {
	background: var(--border-strong);
	border-radius: var(--radius-pill);
	border: 2px solid var(--panel);
}
*::-webkit-scrollbar-thumb:hover {
	background: #565a62;
}

/* --- LAYOUT --- */
header {
	min-height: 56px;
	padding: 10px 20px;
	background: rgba(30, 31, 34, .96);
	backdrop-filter: blur(10px);
	display: flex;
	align-items: center;
	justify-content: space-between;
	border-bottom: 1px solid var(--border);
	box-shadow: var(--shadow-sm);
	gap: 15px;
	position: relative;
	z-index: 20;
}
.app-title {
	display: flex;
	align-items: center;
	gap: 10px;
}
.app-title i {
	color: var(--accent);
}
.app-title h1 {
	margin: 0;
	font-size: 1.05rem;
	font-weight: 700;
	letter-spacing: -.01em;
}
.app-badge {
	font-size: 10.5px;
	font-weight: 600;
	padding: 2px 8px;
	border-radius: var(--radius-pill);
	background: var(--surface);
	color: var(--text-muted);
	border: 1px solid var(--border);
}
.header-actions {
	display: flex;
	align-items: center;
	gap: 10px;
}
.container {
	display: flex;
	flex: 1;
	overflow: hidden;
}
.sidebar {
	width: 320px;
	flex-shrink: 0;
	background: var(--panel);
	border-right: 1px solid var(--border);
	padding: var(--space-3);
	overflow-y: auto;
	display: flex;
	flex-direction: column;
}
.main-content {
	flex: 1;
	display: flex;
	flex-direction: column;
	overflow: hidden;
	min-width: 0;
}

/* --- CARDS (sidebar sections) --- */
.side-card {
	background: var(--surface);
	border: 1px solid var(--border);
	border-radius: var(--radius-md);
	padding: var(--space-3);
	margin-bottom: var(--space-3);
	box-shadow: var(--shadow-sm);
}
.side-card--flush {
	padding: 0;
	background: transparent;
	border: none;
	box-shadow: none;
}
.side-card__title {
	display: flex;
	align-items: center;
	gap: 8px;
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: .05em;
	color: var(--text-muted);
	margin: 0 0 var(--space-3);
}
.field-group {
	margin-bottom: var(--space-3);
}
.field-group:last-child {
	margin-bottom: 0;
}
.field-row {
	display: flex;
	gap: var(--space-2);
	align-items: center;
	margin-bottom: var(--space-3);
}
.field-row > select,
.field-row > input {
	margin-bottom: 0;
}

/* --- FORMS --- */
input[type="text"], select {
	width: 100%;
	padding: 9px 10px;
	background: var(--surface-2);
	border: 1px solid var(--border-strong);
	color: #fff;
	border-radius: var(--radius-sm);
	margin-bottom: var(--space-3);
	font-size: 12.5px;
	font-family: inherit;
}
input[type="text"]::placeholder {
	color: var(--text-dim);
}
input[type="checkbox"] {
	width: 15px;
	height: 15px;
	accent-color: var(--accent);
	cursor: pointer;
}
label {
	display: block;
	margin-bottom: 6px;
	font-weight: 600;
	font-size: 11.5px;
	color: var(--text-muted);
}

/* --- BUTTONS --- */
button {
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 6px;
	padding: 8px 14px;
	border: 1px solid rgba(255,255,255,.08);
	border-radius: var(--radius-sm);
	background: var(--accent);
	color: #fff;
	font-family: inherit;
	font-size: 12.5px;
	font-weight: 600;
	line-height: 1.2;
	white-space: nowrap;
}
button:hover {
	background: var(--accent-hover);
}
button:active {
	transform: translateY(1px);
}
button:disabled {
	opacity: .5;
	cursor: not-allowed;
	transform: none;
}
button.secondary {
	background: var(--surface-2);
	border-color: var(--border-strong);
	color: var(--text);
}
button.secondary:hover {
	background: var(--surface-hover);
	border-color: #565a62;
}
button.danger {
	background: var(--danger);
}
button.danger:hover {
	background: var(--danger-hover);
}
button.btn-sm {
	padding: 5px 10px;
	font-size: 11px;
}
button.btn-icon {
	padding: 8px;
	width: 34px;
	flex-shrink: 0;
}
button.btn-block {
	width: 100%;
}
button.btn-lg {
	padding: 11px 16px;
	font-size: 13px;
	letter-spacing: .02em;
}
button, input, select {
	transition: background var(--transition), border-color var(--transition), box-shadow var(--transition), transform .08s ease, color var(--transition);
}
button:focus-visible, input:focus-visible, select:focus-visible, [tabindex]:focus-visible {
	outline: none;
	box-shadow: 0 0 0 3px var(--accent-soft);
	border-color: var(--accent);
}

/* --- TAGS (exclusiones) --- */
.tag-container {
	background: var(--surface-2);
	border: 1px solid var(--border);
	border-radius: var(--radius-sm);
	padding: 6px;
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	min-height: 34px;
	margin-bottom: 6px;
	max-height: 200px;
	overflow: auto;
}
.tag {
	background: var(--surface-hover);
	border: 1px solid var(--border-strong);
	padding: 3px 6px 3px 10px;
	border-radius: var(--radius-pill);
	font-size: 11px;
	display: flex;
	align-items: center;
	gap: 6px;
}
.tag i {
	width: 16px;
	height: 16px;
	display: grid;
	place-items: center;
	border-radius: 50%;
	color: var(--text-muted);
}
.tag i:hover {
	background: var(--danger-soft);
	color: #ff8f80;
}
.tag.global {
	background: var(--warn-soft);
	border-color: rgba(214,137,16,.4);
	color: #f0c869;
}
.tag.global i {
	color: #f0c869;
}

/* --- COLLAPSIBLE --- */
.collapsible-header {
	background: var(--surface);
	border: 1px solid var(--border);
	padding: 10px var(--space-3);
	cursor: pointer;
	border-radius: var(--radius-sm);
	margin-bottom: var(--space-2);
	font-size: 12.5px;
	font-weight: 600;
	user-select: none;
	display: flex;
	justify-content: space-between;
	align-items: center;
}
.collapsible-header:hover {
	background: var(--surface-hover);
}
.collapsible-header i.fa-chevron-down {
	transition: transform .18s ease;
	color: var(--text-muted);
}
.collapsible-header.is-open i.fa-chevron-down {
	transform: rotate(180deg);
}
.collapsible-content {
	display: none;
	padding: var(--space-2) 2px 2px;
	margin-bottom: var(--space-3);
}

/* --- TOOLBAR --- */
.toolbar {
	padding: 10px var(--space-4);
	background: var(--panel);
	display: flex;
	gap: 10px;
	align-items: center;
	border-bottom: 1px solid var(--border);
	flex-wrap: wrap;
}
.toolbar input[type="text"], .toolbar select {
	margin-bottom: 0;
	width: auto;
}
.toolbar-summary {
	display: flex;
	gap: 7px;
	align-items: center;
	flex-wrap: wrap;
	margin-left: 4px;
}
.summary-chip {
	padding: 4px 10px;
	border: 1px solid var(--border-strong);
	border-radius: var(--radius-pill);
	background: var(--surface);
	color: var(--text-muted);
	font-size: 11px;
}
.summary-chip strong {
	color: #fff;
}
#selIndicator {
	font-size: 11px;
	color: var(--success);
	margin-left: 6px;
	display: none;
}

/* --- LISTA DE ARCHIVOS --- */
.file-list-header {
	position: sticky;
	top: 0;
	z-index: 8;
	padding: 9px 12px;
	background: var(--panel);
	border-bottom: 1px solid var(--border);
	box-shadow: 0 1px 0 var(--border);
	display: grid;
	grid-template-columns: 40px 3fr 1.3fr .6fr .6fr .9fr .9fr 230px;
	font-weight: 700;
	font-size: 11px;
	text-transform: uppercase;
	letter-spacing: .03em;
	color: var(--text-muted);
	gap: 8px;
}
.file-list-header > div[role="button"] {
	cursor: pointer;
	border-radius: var(--radius-sm);
}
.file-list-header > div[role="button"]:hover {
	color: #fff;
}
.file-list {
	overflow-y: auto;
	flex: 1;
	background: var(--bg);
}
.file-row {
	display: grid;
	grid-template-columns: 40px 3fr 1.3fr .6fr .6fr .9fr .9fr 230px;
	padding: 8px 12px;
	border-bottom: 1px solid var(--border);
	align-items: center;
	gap: 8px;
	min-height: 44px;
	content-visibility: auto;
	contain-intrinsic-size: 44px;
}
.file-row:nth-child(even) {
	background: rgba(255,255,255,.012);
}
.file-row:hover {
	background: var(--surface-hover);
}
.file-row .file-name {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	color: #eceef0;
	font-size: 12.5px;
}
.status-badge {
	display: inline-flex;
	max-width: 100%;
	padding: 3px 8px;
	border-radius: var(--radius-pill);
	background: var(--surface);
	border: 1px solid var(--border);
	font-size: 11px;
	font-weight: 600;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.status-diff_size { color: #e9a37c; }
.status-newer_a, .status-newer_b { color: var(--success); }
.status-only_a, .status-only_b { color: #e0c47e; }
.status-diff_name { color: #dcdcaa; font-style: italic; }

.empty-state {
	display: grid;
	place-items: center;
	min-height: 260px;
	color: var(--text-muted);
	text-align: center;
	padding: 30px;
}
.empty-state i {
	font-size: 30px;
	margin-bottom: 12px;
	color: var(--text-dim);
}

/* --- MONITOR EN VIVO --- */
.monitor-btn {
	background: var(--surface);
	border: 1px solid var(--border-strong);
	color: var(--text-muted);
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 7px 14px;
	border-radius: var(--radius-pill);
	font-size: 12px;
	font-weight: 600;
}
.monitor-btn:hover {
	background: var(--surface-hover);
}
.monitor-btn.active {
	background: var(--success-soft);
	border-color: rgba(78,201,176,.5);
	color: var(--success);
}
.monitor-dot {
	width: 8px;
	height: 8px;
	background: var(--text-dim);
	border-radius: 50%;
	display: inline-block;
}
.monitor-btn.active .monitor-dot {
	background: var(--success);
	box-shadow: 0 0 6px var(--success);
	animation: pulse 1.5s infinite;
}
@keyframes pulse {
	0% { opacity: 1; }
	50% { opacity: .4; }
	100% { opacity: 1; }
}

/* --- ANALISIS EN VIVO --- */
.scan-live {
	display: none;
	position: relative;
	padding: 9px 14px;
	background: linear-gradient(180deg, #1c2a35 0%, #182430 100%);
	border-bottom: 1px solid var(--border);
	gap: 12px;
	align-items: center;
}
.scan-live.active {
	display: flex;
}
.scan-live .scan-progress {
	flex: 1;
	height: 7px;
	background: rgba(0,0,0,.35);
	border-radius: var(--radius-pill);
	overflow: hidden;
}
.scan-live .scan-progress > div {
	height: 100%;
	width: 0;
	background: var(--accent);
	transition: width .12s linear;
}
.scan-live small {
	min-width: 220px;
	color: #bcdcf5;
	font-size: 12px;
}

/* --- MODALES --- */
.modal {
	display: none;
	position: fixed;
	z-index: 1000;
	inset: 0;
	overflow: auto;
	background-color: rgba(10,11,12,.72);
	backdrop-filter: blur(2px);
}
.modal-content {
	background-color: var(--panel);
	margin: 2.5% auto;
	padding: 0;
	border: 1px solid var(--border);
	width: 95%;
	height: 90%;
	display: flex;
	flex-direction: column;
	border-radius: var(--radius-lg);
	box-shadow: var(--shadow-lg);
	overflow: hidden;
}
.modal-header {
	padding: 12px 18px;
	background: var(--surface);
	border-bottom: 1px solid var(--border);
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 16px;
	flex-wrap: wrap;
}
.modal-header h3 {
	margin: 0;
	font-size: 1rem;
	display: flex;
	align-items: center;
	gap: 8px;
}
.modal-header-left {
	display: flex;
	align-items: center;
	gap: 20px;
	flex-wrap: wrap;
}
.modal-body {
	padding: 0;
	flex: 1;
	overflow: auto;
	background: var(--bg);
}
.modal-check-label {
	margin: 0;
	font-weight: 500;
	font-size: 12.5px;
	color: var(--text-muted);
	display: flex;
	align-items: center;
	gap: 6px;
	cursor: pointer;
}
.modal-close {
	width: 32px;
	height: 32px;
	flex-shrink: 0;
	border-radius: 50%;
	background: transparent;
	border: 1px solid transparent;
	color: var(--text-muted);
	font-size: 18px;
	padding: 0;
}
.modal-close:hover {
	background: var(--surface-hover);
	color: #fff;
	border-color: var(--border-strong);
}

/* --- LEYENDA DIFF --- */
.diff-legend {
	display: flex;
	gap: 16px;
	align-items: center;
	flex-wrap: wrap;
	padding: 8px 18px;
	background: var(--surface);
	border-bottom: 1px solid var(--border);
	font-size: 11px;
	color: var(--text-muted);
}
.diff-legend span {
	display: inline-flex;
	align-items: center;
	gap: 6px;
}
.diff-legend i {
	width: 10px;
	height: 10px;
	border-radius: 3px;
	display: inline-block;
}
.diff-legend .sw-del { background: #b32d2d; }
.diff-legend .sw-add { background: #2e7d32; }
.diff-legend .sw-mod { background: #8a7a1e; }

/* --- TABLA DIFF --- */
.diff-table {
	width: 100%;
	border-collapse: collapse;
	font-family: var(--font-mono);
	font-size: 12px;
	table-layout: fixed;
}
.diff-table th {
	background: var(--surface);
	color: #ddd;
	padding: 8px;
	text-align: left;
	border-bottom: 1px solid var(--border);
	position: sticky;
	top: 0;
	z-index: 10;
}
.diff-table td {
	padding: 0 4px;
	vertical-align: top;
	border-bottom: 1px solid #26282b;
	word-wrap: break-word;
	white-space: pre-wrap;
}
.diff-table pre {
	margin: 0;
	white-space: pre-wrap;
	word-break: break-all;
}
.line-num {
	display: inline-block;
	width: 30px;
	color: #565a62;
	text-align: right;
	margin-right: 5px;
	user-select: none;
	border-right: 1px solid #333;
	padding-right: 4px;
}
.diff-del { background: rgba(179, 45, 45, .18); }
.diff-add { background: rgba(46, 125, 50, .18); }
.diff-mod { background: rgba(138, 122, 30, .12); }
.diff-del-text {
	background-color: #751818;
	color: #ffa3a3;
	border: 1px solid #b32d2d;
	border-radius: 2px;
}
.diff-add-text {
	background-color: #1b5e20;
	color: #a3ffb5;
	border: 1px solid #2e7d32;
	border-radius: 2px;
}
.btn-diff {
	background: var(--accent);
}

/* --- GESTOR DE RESPALDOS --- */
.backup-tabs {
	display: flex;
	background: var(--surface);
	border-bottom: 1px solid var(--border);
}
.backup-tab {
	flex: 1;
	text-align: center;
	padding: 11px;
	cursor: pointer;
	background: transparent;
	color: var(--text-muted);
	font-size: 12.5px;
	font-weight: 600;
	border-bottom: 2px solid transparent;
}
.backup-tab:hover {
	color: var(--text);
}
.backup-tab.active {
	background: var(--panel);
	color: #fff;
	border-bottom: 2px solid var(--accent);
}
.backup-toolbar {
	display: flex;
	justify-content: space-between;
	align-items: center;
	flex-wrap: wrap;
	gap: 10px;
	margin-bottom: 15px;
	background: var(--surface);
	border: 1px solid var(--border);
	padding: 10px 12px;
	border-radius: var(--radius-sm);
}
.backup-toolbar span {
	font-size: 12px;
	color: var(--text-muted);
}
.backup-toolbar code {
	color: var(--text);
	background: var(--surface-2);
	padding: 2px 6px;
	border-radius: var(--radius-sm);
}
.backup-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 12.5px;
}
.backup-table th {
	text-align: left;
	padding: 8px;
	color: var(--text-muted);
	font-size: 11px;
	text-transform: uppercase;
	letter-spacing: .03em;
	border-bottom: 1px solid var(--border);
}
.backup-table td {
	text-align: left;
	padding: 8px;
	border-bottom: 1px solid var(--border);
}
.backup-table tr:hover td {
	background: var(--surface-hover);
}

/* --- NOTIFICACIONES --- */
.toast-panel {
	position: fixed;
	right: 20px;
	bottom: 20px;
	z-index: 9999;
	width: min(380px, calc(100vw - 30px));
	max-height: min(70vh, 620px);
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 8px;
	overflow-x: hidden;
	overflow-y: auto;
	pointer-events: none;
	background: rgba(24,24,24,.94);
	border: 1px solid var(--border);
	border-radius: var(--radius-md);
	box-shadow: var(--shadow-md);
	backdrop-filter: blur(8px);
	animation: toastContainerIn .2s ease-out;
}
.toast {
	position: relative;
	width: 100%;
	min-width: 0;
	padding: 12px 38px 12px 14px;
	overflow: hidden;
	pointer-events: auto;
	background: var(--surface);
	border: 1px solid var(--border-strong);
	border-left: 4px solid var(--accent);
	border-radius: var(--radius-sm);
	box-shadow: 0 4px 12px rgba(0,0,0,.35);
	animation: slideIn .25s ease-out;
}
.toast.success { border-left-color: var(--success); }
.toast.warn { border-left-color: var(--warn); }
.toast.error { border-left-color: var(--danger); }
.toast-title {
	display: block;
	margin-bottom: 4px;
	color: #fff;
	font-weight: 600;
	line-height: 1.25;
}
.toast-msg {
	display: block;
	color: #ccc;
	font-size: 12px;
	line-height: 1.4;
	overflow-wrap: anywhere;
}
.toast-close {
	position: absolute;
	top: 6px;
	right: 7px;
	width: 25px;
	height: 25px;
	padding: 0;
	display: grid;
	place-items: center;
	color: #bbb;
	background: transparent;
	border: none;
	border-radius: 50%;
	font-size: 16px;
	line-height: 1;
}
.toast-close:hover {
	color: #fff;
	background: #4a4a4a;
}
.progress-bar-bg {
	width: 100%;
	height: 6px;
	margin-top: 10px;
	overflow: hidden;
	background: rgba(0,0,0,.35);
	border-radius: var(--radius-sm);
}
.progress-bar-fill {
	width: 0%;
	height: 100%;
	background: var(--accent);
	transition: width .1s linear;
}
.toast.removing {
	animation: slideOut .2s ease-in forwards;
}
@keyframes toastContainerIn {
	from { opacity: 0; transform: translateY(12px); }
	to { opacity: 1; transform: translateY(0); }
}
@keyframes slideIn {
	from { opacity: 0; transform: translateX(35px); }
	to { opacity: 1; transform: translateX(0); }
}
@keyframes slideOut {
	to { opacity: 0; transform: translateX(35px); max-height: 0; margin: 0; padding-top: 0; padding-bottom: 0; }
}

/* --- RESPONSIVE --- */
@media (max-width: 1100px) {
	.sidebar { width: 280px; }
	.file-list-header, .file-row {
		grid-template-columns: 38px minmax(220px,3fr) 1.2fr .7fr .7fr 1fr 1fr 190px;
	}
	.file-list-header > div:nth-child(6), .file-list-header > div:nth-child(7),
	.file-row > div:nth-child(6), .file-row > div:nth-child(7) { display: none; }
}
@media (max-width: 760px) {
	body { height: auto; min-height: 100vh; }
	.container { display: block; overflow: visible; }
	.sidebar { width: 100%; border-right: 0; border-bottom: 1px solid var(--border); }
	.main-content { min-height: 65vh; }
	.file-list-header { display: none; }
	.file-row { grid-template-columns: 32px 1fr; gap: 6px; padding: 10px; }
	.file-row > div:nth-child(n+3) { grid-column: 2; }
	.file-row > div:nth-child(4), .file-row > div:nth-child(5),
	.file-row > div:nth-child(6), .file-row > div:nth-child(7) { display: none; }
	.toolbar { padding: 10px; }
	.toolbar input[type="text"], .toolbar select { width: 100%; }
	.modal-content { width: 100%; height: 100%; margin: 0; border-radius: 0; }
}

/* Respeta la preferencia del sistema de reducir animaciones */
@media (prefers-reduced-motion: reduce) {
	*, *::before, *::after {
		animation-duration: .001ms !important;
		animation-iteration-count: 1 !important;
		transition-duration: .001ms !important;
	}
}
</style>
</head>
<body>
<div id="diffModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="diffTitle">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-header-left">
        <h3 id="diffTitle"><i class="fas fa-code-compare" aria-hidden="true"></i> Comparación de Archivos</h3>
        <label class="modal-check-label" for="showOnlyDiffs">
          <input type="checkbox" id="showOnlyDiffs" onchange="toggleDiffView()">
          👁️ Ver solo cambios
        </label>
      </div>
      <button type="button" class="modal-close" onclick="closeDiffModal()" aria-label="Cerrar comparación">&times;</button>
    </div>
    <div class="diff-legend">
      <span><i class="sw-del" aria-hidden="true"></i> Eliminado</span>
      <span><i class="sw-add" aria-hidden="true"></i> Agregado</span>
      <span><i class="sw-mod" aria-hidden="true"></i> Modificado</span>
    </div>
    <div id="diffOutput" class="modal-body"></div>
  </div>
</div>
<div id="backupModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="backupTitle">
  <div class="modal-content" style="width:80%; height:80%;">
    <div class="modal-header">
      <h3 id="backupTitle"><i class="fas fa-history" aria-hidden="true"></i> Gestor de Respaldos</h3>
      <button type="button" class="modal-close" onclick="$('#backupModal').hide()" aria-label="Cerrar gestor de respaldos">&times;</button>
    </div>
    <div class="backup-tabs" role="tablist">
      <div class="backup-tab active" id="tabA" role="tab" tabindex="0" aria-selected="true" onclick="switchBackupTarget('A')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();switchBackupTarget('A');}">Respaldos en Ruta A</div>
      <div class="backup-tab" id="tabB" role="tab" tabindex="0" aria-selected="false" onclick="switchBackupTarget('B')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();switchBackupTarget('B');}">Respaldos en Ruta B</div>
    </div>
    <div class="modal-body" style="padding:15px;">
      <div class="backup-toolbar">
        <span>Ubicación: <code id="lblBackupPath"></code></span>
        <button onclick="cleanupBackups()" class="danger btn-sm" type="button"><i class="fas fa-trash-alt" aria-hidden="true"></i> Limpiar &gt; 14 días</button>
      </div>
      <table class="backup-table">
        <thead>
          <tr>
            <th>Archivo Original</th>
            <th>Fecha Respaldo</th>
            <th>Tamaño</th>
            <th>Acción</th>
          </tr>
        </thead>
        <tbody id="backupListBody">
        </tbody>
      </table>
    </div>
  </div>
</div>
<div id="securityModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="securityTitle">
  <div class="modal-content" style="width:520px;">
    <div class="modal-header">
      <h3 id="securityTitle"><i class="fas fa-shield-halved" aria-hidden="true"></i> Seguridad</h3>
      <button type="button" class="modal-close" onclick="$('#securityModal').hide()" aria-label="Cerrar seguridad">&times;</button>
    </div>
    <div class="modal-body" style="padding:15px;">
      <label for="secAllowedRoots">Directorios permitidos (uno por línea)</label>
      <textarea id="secAllowedRoots" style="width:100%;min-height:110px;font-family:ui-monospace,Consolas,monospace;font-size:.82rem;"></textarea>
      <button onclick="saveAllowedRoots()" class="btn-block" type="button" style="margin-top:8px;"><i class="fas fa-save" aria-hidden="true"></i> Guardar directorios permitidos</button>
      <hr style="margin:18px 0;opacity:.15;">
      <label for="secCurrentPass">Contraseña actual</label>
      <input type="password" id="secCurrentPass" autocomplete="current-password" style="width:100%;">
      <label for="secNewPass">Nueva contraseña</label>
      <input type="password" id="secNewPass" autocomplete="new-password" style="width:100%;">
      <button onclick="changePassword()" class="btn-block secondary" type="button" style="margin-top:8px;"><i class="fas fa-key" aria-hidden="true"></i> Cambiar contraseña</button>
    </div>
  </div>
</div>
<header>
  <div class="app-title">
    <i class="fas fa-sync fa-lg" aria-hidden="true"></i>
    <h1>SyncMaster</h1>
    <span class="app-badge">v4.5</span>
  </div>
  <div class="header-actions">
    <button id="btnMonitor" class="monitor-btn" type="button" onclick="toggleMonitor()" aria-pressed="false">
      <span class="monitor-dot" aria-hidden="true"></span>
      <span>Monitor: <b id="lblMonitor">OFF</b></span>
    </button>
    <button onclick="openBackupManager()" class="secondary" type="button"><i class="fas fa-box-open" aria-hidden="true"></i> Ver Respaldos</button>
    <button onclick="openSecurityModal()" class="secondary" type="button"><i class="fas fa-shield-halved" aria-hidden="true"></i> Seguridad</button>
    <button onclick="doLogout()" class="secondary" type="button"><i class="fas fa-right-from-bracket" aria-hidden="true"></i> Salir</button>
  </div>
</header>
<div class="container">
  <div class="sidebar">
    <div class="side-card">
      <div class="side-card__title"><i class="fas fa-sliders" aria-hidden="true"></i> Perfil</div>
      <div class="field-row">
        <select id="configSelect" onchange="loadProfile()" aria-label="Seleccionar perfil guardado">
          <option value="">-- Nuevo --</option>
        </select>
        <button onclick="deleteProfile()" class="danger btn-icon" type="button" title="Eliminar perfil" aria-label="Eliminar perfil"><i class="fas fa-trash" aria-hidden="true"></i></button>
      </div>
      <div class="field-group">
        <label for="pathA">Origen (A)</label>
        <input type="text" id="pathA" placeholder="/ruta/al/origen" autocomplete="off" spellcheck="false">
      </div>
      <div class="field-group">
        <label for="pathB">Destino (B)</label>
        <input type="text" id="pathB" placeholder="/ruta/al/destino" autocomplete="off" spellcheck="false">
      </div>
      <div class="field-row" style="margin-bottom:0;">
        <input type="text" id="configName" placeholder="Nombre del perfil" autocomplete="off" aria-label="Nombre del perfil a guardar">
        <button onclick="saveProfile()" class="secondary" type="button"><i class="fas fa-save" aria-hidden="true"></i> Guardar</button>
      </div>
    </div>
    <div class="side-card side-card--flush">
      <div class="collapsible-header" role="button" tabindex="0" aria-expanded="false" aria-controls="excludesPanel" onclick="toggleCollapsible(this,'excludesPanel')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();toggleCollapsible(this,'excludesPanel');}">
        <span><i class="fas fa-filter" aria-hidden="true"></i> Config. Exclusiones</span>
        <i class="fas fa-chevron-down" aria-hidden="true"></i>
      </div>
      <div id="excludesPanel" class="collapsible-content">
        <label id="globalExcludesLabel">Exclusiones Globales</label>
        <div class="tag-container" id="globalTagList" role="list" aria-labelledby="globalExcludesLabel"></div>
        <input type="text" class="smart-input" placeholder="*.log, DocumentosPension6#.php, reporte3@.txt..." data-type="global" aria-label="Agregar patrón de exclusión global">
        <button onclick="saveGlobalExcludes()" class="btn-sm secondary" type="button" style="margin-bottom:var(--space-4)">Guardar Globales</button>
        <label id="profileExcludesLabel">Exclusiones Perfil</label>
        <div class="tag-container" id="profileTagList" role="list" aria-labelledby="profileExcludesLabel"></div>
        <input type="text" class="smart-input" placeholder="Ej.: *.tmp, archivo6#.php, modulo3@.js" data-type="profile" aria-label="Agregar patrón de exclusión del perfil">
      </div>
    </div>
    <div style="flex:1;"></div>
    <button onclick="startScan(false)" class="btn-block btn-lg" type="button"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ANALIZAR</button>
  </div>
  <div class="main-content">
    <div class="toolbar">
      <input type="text" id="filterName" onkeyup="updateView()" placeholder="Filtrar nombre..." style="width:170px;" aria-label="Filtrar por nombre de archivo">
      <select id="filterStatus" onchange="updateView()" style="width:190px;" aria-label="Filtrar por estado">
        <option value="all">Estado: Todos</option>
      </select>
      <select id="filterSelection" onchange="updateView()" style="width:150px;" aria-label="Filtrar por selección">
        <option value="all">Todo (Sel/No)</option>
        <option value="selected">Solo Selecc.</option>
        <option value="unselected">Solo No Selecc.</option>
      </select>
      <div class="toolbar-summary" id="toolbarSummary"></div>
      <span style="flex:1;"></span>
      <button onclick="addSelectedToExcludes()" class="btn-sm danger" type="button" title="Excluir seleccionados"><i class="fas fa-ban" aria-hidden="true"></i> Excluir Sel.</button>
      <span id="selIndicator"><i class="fas fa-check" aria-hidden="true"></i> Guardado</span>
      <button onclick="syncSelected('a_to_b')" class="btn-sm" type="button">A &rarr; B</button>
      <button onclick="syncSelected('b_to_a')" class="btn-sm secondary" type="button">B &rarr; A</button>
    </div>
    <div id="scanLive" class="scan-live" aria-live="polite"> <i class="fas fa-cogs fa-spin" aria-hidden="true"></i> <small id="scanLiveText">Preparando análisis...</small>
      <div class="scan-progress">
        <div id="scanLiveFill"></div>
      </div>
      <button id="btnCancelScan" class="btn-sm danger" type="button" onclick="cancelParallelScan()">Cancelar</button>
    </div>
    <div class="file-list-header">
      <div style="text-align:center;">
        <input type="checkbox" id="selectAll" aria-label="Seleccionar todos los archivos visibles">
      </div>
      <div role="button" tabindex="0" onclick="sort('path')" onkeydown="if(event.key==='Enter'){sort('path')}">Archivo</div>
      <div role="button" tabindex="0" onclick="sort('statusLabel')" onkeydown="if(event.key==='Enter'){sort('statusLabel')}">Estado</div>
      <div>Tam A</div>
      <div>Tam B</div>
      <div>Fecha A</div>
      <div>Fecha B</div>
      <div>Acción</div>
    </div>
    <div id="results" class="file-list"></div>
  </div>
</div>
<script>
let csrfToken = '<?= addslashes( $GLOBALS[ 'CSRF_TOKEN' ] ?? '' ) ?>';
let allFiles = [], selected = new Set();
let globalExcludes = [], profileExcludes = [];
let sortKey = 'path', sortAsc = true;
let selSaveTimeout;
let currentBackupTarget = 'B';
let monitorInterval = null;
let isMonitoring = false;
let activeScan = null;
let scanSequence = 0;

// CONTENEDOR DE NOTIFICACIONES
const NOTIFICATION_DEFAULT_DURATION = 10000;
const notificationRegistry = new Map();

function notificationEscape(value) {
    return $('<div>').text(value == null ? '' : String(value)).html();
}

function notificationKey(title, type) {
    return `${String(type || 'info').toLowerCase()}::${String(title || '').trim().toLowerCase()}`;
}

function ensureNotificationContainer() {
    let $container = $('#toast-container');
    if (!$container.length) {
        $container = $('<div>', {
            id: 'toast-container',
            class: 'toast-panel',
            role: 'region',
            'aria-label': 'Notificaciones',
            'aria-live': 'polite'
        }).appendTo('body');
    }
    return $container;
}

function clearNotificationTimer(id) {
    const item = notificationRegistry.get(id);
    if (item?.timer) {
        clearTimeout(item.timer);
        item.timer = null;
    }
}

function scheduleNotificationClose(id, duration) {
    const item = notificationRegistry.get(id);
    if (!item) return;

    clearNotificationTimer(id);
    item.duration = Number.isFinite(Number(duration)) ? Math.max(0, Number(duration)) : NOTIFICATION_DEFAULT_DURATION;

    if (item.duration > 0) {
        item.timer = setTimeout(() => closeNotification(id), item.duration);
    }
}

function showNotification(title, msg, type = 'info', duration = NOTIFICATION_DEFAULT_DURATION) {
    const normalizedType = ['success', 'warn', 'error', 'info'].includes(type) ? type : 'info';
    const key = notificationKey(title, normalizedType);
    const existing = Array.from(notificationRegistry.values()).find(item => item.key === key);

    if (existing && $(`#${existing.id}`).length) {
        const $toast = $(`#${existing.id}`);
        $toast.removeClass('info success warn error removing').addClass(normalizedType);
        $toast.find('.toast-title').text(title);
        $toast.find('.toast-msg').text(msg);
        $toast.attr('aria-label', `${title}: ${msg}`);
        existing.type = normalizedType;
        existing.title = title;
        scheduleNotificationClose(existing.id, duration);
        return existing.id;
    }

    const id = `toast-${Date.now()}-${Math.floor(Math.random() * 100000)}`;
    const $container = ensureNotificationContainer();
    const html = `
        <div id="${id}" class="toast ${normalizedType}" data-notification-key="${notificationEscape(key)}" aria-label="${notificationEscape(`${title}: ${msg}`)}">
            <button type="button" class="toast-close" aria-label="Cerrar notificación" onclick="closeNotification('${id}')">&times;</button>
            <span class="toast-title">${notificationEscape(title)}</span>
            <span class="toast-msg" id="${id}-msg">${notificationEscape(msg)}</span>
            <div class="progress-bar-bg" id="${id}-prog-bg" style="display:none;">
                <div class="progress-bar-fill" id="${id}-prog-fill"></div>
            </div>
        </div>`;

    $container.append(html);
    notificationRegistry.set(id, {
        id,
        key,
        title,
        type: normalizedType,
        duration: 0,
        timer: null
    });
    scheduleNotificationClose(id, duration);
    return id;
}

function updateNotificationProgress(id, msg, current, total) {
    const item = notificationRegistry.get(id);
    const $toast = $(`#${id}`);
    if (!item || !$toast.length) return;

    const safeCurrent = Math.max(0, Number(current) || 0);
    const safeTotal = Math.max(0, Number(total) || 0);
    const pct = safeTotal > 0 ? Math.min(100, Math.max(0, (safeCurrent / safeTotal) * 100)) : 0;

    $toast.find('.toast-msg').text(msg);
    $toast.find('.progress-bar-bg').show();
    $toast.find('.progress-bar-fill').css('width', `${pct}%`);
    $toast.attr('aria-label', `${item.title}: ${msg}`);

    if (item.duration > 0) scheduleNotificationClose(id, item.duration);
}

function closeNotification(id) {
    const item = notificationRegistry.get(id);
    clearNotificationTimer(id);

    const $toast = $(`#${id}`);
    if (!$toast.length) {
        notificationRegistry.delete(id);
        removeNotificationContainerIfEmpty();
        return;
    }

    if ($toast.hasClass('removing')) return;
    $toast.addClass('removing');

    setTimeout(() => {
        $toast.remove();
        notificationRegistry.delete(id);
        removeNotificationContainerIfEmpty();
    }, 220);
}

function removeNotificationContainerIfEmpty() {
    const $container = $('#toast-container');
    if ($container.length && $container.children('.toast').length === 0) {
        $container.remove();
    }
}

$(document).ready(() => {
    refreshProfiles(); loadGlobalExcludes();
    $('.smart-input').on('keypress paste', function(e) {
        if (e.type === 'keypress' && e.which !== 13 && e.which !== 44) return;
        let val = (e.type === 'paste') ? null : this.value;
        if(e.type === 'paste') setTimeout(() => processInput(this), 10); else { e.preventDefault(); processInput(this, val); }
    });
    $(document).on('change', '.chk', function() { this.checked ? selected.add(this.value) : selected.delete(this.value); triggerSelectionSave(); updateSummary($('#results .file-row').length); if($('#filterSelection').val()!=='all') updateView(true); });
    $('#selectAll').change(function() { const c=this.checked; $('#results .chk').each(function(){ this.checked=c; c ? selected.add(this.value) : selected.delete(this.value); }); triggerSelectionSave(); updateSummary($('#results .file-row').length); if($('#filterSelection').val()!=='all') updateView(true); });
    window.onclick = function(event) { if (event.target == document.getElementById('diffModal')) closeDiffModal(); if (event.target == document.getElementById('backupModal')) $('#backupModal').hide(); }
    $(document).on('keydown', function(e) {
        if (e.key !== 'Escape') return;
        if ($('#diffModal').is(':visible')) closeDiffModal();
        else if ($('#backupModal').is(':visible')) $('#backupModal').hide();
    });
});

function toggleCollapsible(headerEl, panelId) {
    const $panel = $('#' + panelId);
    const wasOpen = $panel.is(':visible');
    $panel.stop(true, true).slideToggle(180);
    headerEl.setAttribute('aria-expanded', String(!wasOpen));
    headerEl.classList.toggle('is-open', !wasOpen);
}

function processInput(input, overrideVal = null) {
    const raw = overrideVal !== null ? overrideVal : input.value;
    const type = $(input).data('type');
    raw.split(',').forEach(p => { const val = p.trim(); if(!val) return; const list = (type === 'global') ? globalExcludes : profileExcludes; if(!list.includes(val)) list.push(val); });
    renderTags(type); input.value = '';
}

function commitPendingExcludes() {
    $('.smart-input').each(function() {
        const value = String(this.value || '').trim();
        if (value !== '') processInput(this, value);
    });
}

function run(action, data, cb, silent = false, onError = null) {
    const notifId = silent ? null : showNotification('Procesando', `Ejecutando: ${action}...`, 'info', 0);
    const payload = Object.assign({}, data || {}, { action, csrf: csrfToken });

    return $.ajax({
        url: '',
        method: 'POST',
        data: payload,
        dataType: 'json',
        cache: false
    }).done(res => {
        if (notifId) closeNotification(notifId);
        if (!res || res.status !== 'success') {
            const message = res?.message || 'El servidor no pudo completar la operación.';
            if (typeof onError === 'function') onError(message, res);
            if (!silent) showNotification('Error', message, 'error');
            return;
        }
        if (typeof cb === 'function') cb(res);
    }).fail(xhr => {
        if (notifId) closeNotification(notifId);
        if (xhr.status === 401 || xhr.status === 403) { location.reload(); return; }
        const message = xhr.responseJSON?.message || xhr.responseText || 'Fallo de red o servidor.';
        if (typeof onError === 'function') onError(message, xhr.responseJSON || null);
        if (!silent) showNotification('Error', message, 'error');
        console.error('Solicitud fallida:', action, xhr.status, message);
    });
}

// --- LOGICA DE MONITOREO ---
function toggleMonitor() {
    isMonitoring = !isMonitoring;
    if(isMonitoring) {
        $('#btnMonitor').addClass('active').attr('aria-pressed', 'true'); $('#lblMonitor').text('ON');
        startScan(true);
        monitorInterval = setInterval(() => {
            if($('#diffModal').is(':visible') || $('#backupModal').is(':visible') || activeScan || bulkSyncState) return;
            startScan(true);
        }, 3000);
    } else {
        $('#btnMonitor').removeClass('active').attr('aria-pressed', 'false'); $('#lblMonitor').text('OFF');
        clearInterval(monitorInterval);
    }
}

function startScan(silent = false) {
    commitPendingExcludes();

    const pathA = $('#pathA').val().trim();
    const pathB = $('#pathB').val().trim();
    if(!pathA || !pathB) return;

    cancelParallelScan(true);
    const scanId = ++scanSequence;
    const concurrency = Math.max(2, Math.min(6, Number(navigator.hardwareConcurrency || 4) - 1));
    const batchSize = 60;
    const startedAt = performance.now();
    const notifId = silent ? null : showNotification('Análisis iniciado', 'Enumerando directorios...', 'info', 0);

    activeScan = {
        id: scanId,
        cancelled: false,
        requests: [],
        jobId: null,
        total: 0,
        processed: 0,
        nextOffset: 0,
        running: 0,
        completedWorkers: 0,
        concurrency,
        batchSize,
        notifId,
        silent,
        startedAt
    };

    allFiles = [];
    $('#scanLive').addClass('active');
    $('#scanLiveFill').css('width', '0%');
    $('#scanLiveText').text('Enumerando directorios...');
    $('#results').html('<div style="padding:20px;text-align:center;">Preparando análisis paralelo...</div>');

    const req = $.ajax({
        url: '', method: 'POST', dataType: 'json',
        data: {
            action: 'scan_prepare',
            pathA,
            pathB,
            globalExcludes: JSON.stringify(globalExcludes),
            profileExcludes: JSON.stringify(profileExcludes),
            csrf: csrfToken
        }
    });
    activeScan.requests.push(req);

    req.done(res => {
        if (!activeScan || activeScan.id !== scanId || activeScan.cancelled) return;
        if (res.status !== 'success') return failParallelScan(res.message || 'No se pudo preparar el análisis.');

        activeScan.jobId = res.jobId;
        activeScan.total = Number(res.total || 0);
        $('#scanLiveText').text(`Inicio: ${res.filesA} archivos en A, ${res.filesB} en B. ${concurrency} workers activos.`);
        if (notifId) updateNotificationProgress(notifId, `0 de ${activeScan.total} archivos procesados`, 0, activeScan.total);

        if (activeScan.total === 0) return finishParallelScan(scanId);
        for (let i = 0; i < concurrency; i++) dispatchNextScanBatch(scanId);
    }).fail((xhr, status) => {
        if (status !== 'abort') failParallelScan('Fallo al preparar el análisis de directorios.');
    });
}

function dispatchNextScanBatch(scanId) {
    const scan = activeScan;
    if (!scan || scan.id !== scanId || scan.cancelled) return;

    const offset = scan.nextOffset;
    if (offset >= scan.total) {
        if (scan.running === 0) finishParallelScan(scanId);
        return;
    }

    scan.nextOffset += scan.batchSize;
    scan.running++;

    const req = $.ajax({
        url:'', method:'POST', dataType:'json',
        data:{ action:'scan_batch', jobId:scan.jobId, offset, limit:scan.batchSize, csrf: csrfToken }
    });
    scan.requests.push(req);

    req.done(res => {
        if (!activeScan || activeScan.id !== scanId || activeScan.cancelled) return;
        if (res.status !== 'success') return failParallelScan(res.message || 'Error procesando un lote.');

        if (Array.isArray(res.data) && res.data.length) {
            allFiles.push(...res.data);
            updateView(true);
        }
        scan.processed += Number(res.processed || 0);
        const pct = scan.total ? Math.min(100, (scan.processed / scan.total) * 100) : 100;
        const elapsed = Math.max(.001, (performance.now() - scan.startedAt) / 1000);
        const rate = Math.round(scan.processed / elapsed);
        const text = `Progreso: ${scan.processed}/${scan.total} (${pct.toFixed(1)}%) · ${rate} archivos/s · ${allFiles.length} diferencias`;
        $('#scanLiveText').text(text);
        $('#scanLiveFill').css('width', pct + '%');
        if (scan.notifId) updateNotificationProgress(scan.notifId, text, scan.processed, scan.total);
    }).fail((xhr, status) => {
        if (status !== 'abort') failParallelScan('Un worker perdió comunicación con el servidor.');
    }).always(() => {
        if (!activeScan || activeScan.id !== scanId) return;
        scan.running = Math.max(0, scan.running - 1);
        if (!scan.cancelled) dispatchNextScanBatch(scanId);
    });
}

function finishParallelScan(scanId) {
    const scan = activeScan;
    if (!scan || scan.id !== scanId || scan.cancelled) return;
    const elapsed = ((performance.now() - scan.startedAt) / 1000).toFixed(2);
    const jobId = scan.jobId;

    $('#scanLiveFill').css('width', '100%');
    $('#scanLiveText').text(`Finalizado: ${scan.processed} archivos en ${elapsed}s · ${allFiles.length} diferencias.`);
    updateView(true);

    if (scan.notifId) {
        closeNotification(scan.notifId);
        showNotification('Análisis finalizado', `${scan.processed} archivos procesados; ${allFiles.length} diferencias en ${elapsed}s.`, 'success', 5000);
    }

    activeScan = null;
    if (jobId) $.post('', {action:'scan_finish', jobId, csrf: csrfToken});
    setTimeout(() => { if (!activeScan) $('#scanLive').removeClass('active'); }, 1800);
}

function failParallelScan(message) {
    const scan = activeScan;
    if (scan?.notifId) closeNotification(scan.notifId);
    cancelParallelScan(true);
    $('#scanLive').removeClass('active');
    showNotification('Error de análisis', message, 'error', 6000);
}

function cancelParallelScan(silent = false) {
    const scan = activeScan;
    if (!scan) return;
    scan.cancelled = true;
    scan.requests.forEach(req => { try { req.abort(); } catch(e) {} });
    if (scan.jobId) $.post('', {action:'scan_finish', jobId:scan.jobId, csrf: csrfToken});
    if (scan.notifId) closeNotification(scan.notifId);
    activeScan = null;
    $('#scanLive').removeClass('active');
    if (!silent) showNotification('Análisis cancelado', 'Los workers fueron detenidos sin bloquear la interfaz.', 'warn', 3500);
}

function renderTags(type) {
    const list = type === 'global' ? globalExcludes : profileExcludes;
    const container = type === 'global' ? $('#globalTagList') : $('#profileTagList');
    container.empty();
    list.forEach((ex, i) => {
        const $tag = $('<div>', {class: `tag ${type}`});
        $('<span>').text(ex).appendTo($tag);
        $('<i>', {class:'fas fa-times', role:'button', tabindex:0, title:'Eliminar exclusión'})
            .on('click keydown', e => { if (e.type === 'click' || e.key === 'Enter' || e.key === ' ') removeExclude(type, i); })
            .appendTo($tag);
        container.append($tag);
    });
}
function removeExclude(type, idx) { (type === 'global' ? globalExcludes : profileExcludes).splice(idx, 1); renderTags(type); }

function addSelectedToExcludes() {
    if (selected.size === 0) return showNotification('Aviso', 'Nada seleccionado.', 'warn');
    if (!confirm(`¿Excluir ${selected.size} archivos?`)) return;
    selected.forEach(path => { if (!profileExcludes.includes(path)) profileExcludes.push(path); });
    renderTags('profile');
    selected.clear();
    triggerSelectionSave();
    startScan(false);
}

// BACKUPS
function openBackupManager() {
    if (!$('#pathA').val() || !$('#pathB').val()) return showNotification('Error', 'Define las Rutas A y B.', 'error');
    $('#backupModal').show();
    switchBackupTarget('B');
}
function switchBackupTarget(target) {
    currentBackupTarget = target;
    $('.backup-tab').removeClass('active').attr('aria-selected', 'false');
    $('#tab' + target).addClass('active').attr('aria-selected', 'true');
    $('#lblBackupPath').text((target === 'A' ? $('#pathA').val() : $('#pathB').val()) + '/RESPALDO');
    $('#backupListBody').html('<tr><td colspan="4">Cargando...</td></tr>');
    run('list_backups', {pathA:$('#pathA').val(), pathB:$('#pathB').val(), target}, res => {
        const $body = $('#backupListBody').empty();
        if (!Array.isArray(res.data) || !res.data.length) {
            $body.html('<tr><td colspan="4" style="text-align:center">Carpeta vacía o no existe</td></tr>');
            return;
        }
        res.data.forEach(b => {
            const $tr = $('<tr>');
            $('<td>').css('color','#4ec9b0').text(b.originalFile).appendTo($tr);
            $('<td>').text(b.date).appendTo($tr);
            $('<td>').text(b.size).appendTo($tr);
            const $td = $('<td>').appendTo($tr);
            $('<button>', {class:'btn-sm', html:'<i class="fas fa-undo"></i> Restaurar'})
                .on('click', () => restoreBackup(b.backupFile)).appendTo($td);
            $body.append($tr);
        });
    });
}
function restoreBackup(file) {
    if (!confirm(`¿Restaurar archivo en Ruta ${currentBackupTarget}? El destino actual se respaldará primero.`)) return;
    run('restore_backup', {pathA:$('#pathA').val(), pathB:$('#pathB').val(), target:currentBackupTarget, file}, res => {
        showNotification('Éxito', res.message, 'success');
        switchBackupTarget(currentBackupTarget);
        startScan(false);
    });
}
function cleanupBackups() {
    if (!confirm(`¿Eliminar respaldos mayores a 14 días en Ruta ${currentBackupTarget}?`)) return;
    run('cleanup_backups', {pathA:$('#pathA').val(), pathB:$('#pathB').val(), target:currentBackupTarget, days:14}, res => {
        showNotification('Limpieza', res.message, 'success');
        switchBackupTarget(currentBackupTarget);
    });
}

// DIFF
let activeDiffRequest = null;
function showDiff(fileA, fileB) {
    if (!fileA || !fileB) return showNotification('DIFF', 'La comparación requiere que el archivo exista en ambos lados.', 'warn');
    if (activeDiffRequest && activeDiffRequest.readyState !== 4) activeDiffRequest.abort();

    $('#diffTitle').text(`Diff: ${fileA} ↔ ${fileB}`);
    $('#diffOutput').html('<div style="padding:20px;text-align:center;">Abriendo ambos archivos y comparando líneas...</div>');
    $('#diffModal').show();
    $('#showOnlyDiffs').prop('checked', false);

    activeDiffRequest = run('diff', {fileA, fileB, pathA:$('#pathA').val(), pathB:$('#pathB').val()}, res => {
        $('#diffOutput').html(res.html);
    }, true, message => {
        $('#diffOutput').html(`<div style="padding:24px;color:#ffb4b4;"><strong>No se pudo generar el DIFF.</strong><br>${notificationEscape(message)}</div>`);
        showNotification('Error en DIFF', message, 'error', 8000);
    });
}
function closeDiffModal() {
    if (activeDiffRequest && activeDiffRequest.readyState !== 4) activeDiffRequest.abort();
    activeDiffRequest = null;
    $('#diffModal').hide();
}
function toggleDiffView() { $('#showOnlyDiffs').is(':checked') ? $('.diff-equal').hide() : $('.diff-equal').show(); }

// PERFILES
function saveProfile() {
    commitPendingExcludes();
    const name = $('#configName').val().trim();
    if (!name) return showNotification('Aviso', 'Falta nombre del perfil.', 'warn');
    run('save_profile', {name, pathA:$('#pathA').val(), pathB:$('#pathB').val(), profileExcludes:JSON.stringify(profileExcludes)}, () => {
        showNotification('Éxito', 'Perfil guardado.', 'success');
        refreshProfiles();
    });
}
function loadProfile() {
    const name = $('#configSelect').val(); if (!name) return;
    cancelParallelScan(true);
    run('load_profile', {name}, res => {
        $('#configName').val(name); $('#pathA').val(res.data.pathA || ''); $('#pathB').val(res.data.pathB || '');
        profileExcludes = Array.isArray(res.data.profileExcludes) ? res.data.profileExcludes : []; renderTags('profile');
        selected = new Set(Array.isArray(res.data.selectedFiles) ? res.data.selectedFiles : []); allFiles = []; updateView(false);
    });
}
function triggerSelectionSave() {
    $('#selIndicator').hide(); clearTimeout(selSaveTimeout);
    const name = $('#configName').val().trim(); if (!name) return;
    selSaveTimeout = setTimeout(() => {
        run('save_selection', {name, selectedFiles:Array.from(selected)}, () => $('#selIndicator').stop(true,true).fadeIn().delay(700).fadeOut(), true);
    }, 600);
}
function saveGlobalExcludes() {
    commitPendingExcludes();
    run('save_global_excludes', {excludes:JSON.stringify(globalExcludes)}, () => showNotification('Éxito', 'Exclusiones globales guardadas.', 'success'));
}
function loadGlobalExcludes() { run('load_global_excludes', {}, res => { globalExcludes = Array.isArray(res.data) ? res.data : []; renderTags('global'); }, true); }

// --- SEGURIDAD ---
function openSecurityModal() {
    run('get_security_info', {}, res => {
        $('#secAllowedRoots').val(Array.isArray(res.allowedRoots) ? res.allowedRoots.join('\n') : '');
        $('#secCurrentPass, #secNewPass').val('');
        $('#securityModal').show();
    }, true);
}

function saveAllowedRoots() {
    run('update_allowed_roots', { allowedRoots: $('#secAllowedRoots').val() }, () => {
        showNotification('Seguridad', 'Directorios permitidos actualizados.', 'success', 3500);
    });
}

function changePassword() {
    const currentPassword = $('#secCurrentPass').val();
    const newPassword = $('#secNewPass').val();
    if (!currentPassword || !newPassword) { showNotification('Seguridad', 'Completa ambos campos de contraseña.', 'error'); return; }
    run('change_password', { currentPassword, newPassword }, () => {
        $('#secCurrentPass, #secNewPass').val('');
        showNotification('Seguridad', 'Contraseña actualizada.', 'success', 3500);
    });
}

function doLogout() {
    run('logout', {}, () => location.reload(), true, () => location.reload());
}
function refreshProfiles() {
    run('list_profiles', {}, res => {
        const current = $('#configSelect').val();
        const $s = $('#configSelect').empty().append($('<option>', {value:'', text:'-- Nuevo --'}));
        (res.data || []).forEach(c => $s.append($('<option>', {value:c, text:c})));
        if (current && (res.data || []).includes(current)) $s.val(current);
    }, true);
}
function deleteProfile() {
    const name = $('#configSelect').val();
    if (name && confirm('¿Borrar perfil?')) run('delete_profile', {name}, () => {
        $('#configName').val(''); refreshProfiles(); showNotification('Eliminado', 'Perfil eliminado.', 'success');
    });
}

// UI
function sort(key) { if (sortKey === key) sortAsc = !sortAsc; else { sortKey = key; sortAsc = true; } updateView(true); }
function escapeHtml(value) { return $('<div>').text(value == null ? '' : String(value)).html(); }
function escapeAttr(value) { return escapeHtml(value).replace(/`/g, '&#96;'); }

function updateStatusFilter() {
    const $filter = $('#filterStatus'); if (!$filter.length) return;
    const currentValue = String($filter.val() || 'all');
    const statuses = new Map();
    allFiles.forEach(file => {
        const status = String(file?.status || '').trim(); if (!status) return;
        const label = String(file?.statusLabel || status).trim() || status;
        const item = statuses.get(status) || {status, label, count:0}; item.count++; statuses.set(status, item);
    });
    const preferredOrder = ['only_a','only_b','diff_size','newer_a','newer_b','diff_name'];
    const orderIndex = new Map(preferredOrder.map((status,index)=>[status,index]));
    const options = Array.from(statuses.values()).sort((a,b) => {
        const oa = orderIndex.has(a.status) ? orderIndex.get(a.status) : 9999;
        const ob = orderIndex.has(b.status) ? orderIndex.get(b.status) : 9999;
        return oa !== ob ? oa - ob : a.label.localeCompare(b.label,'es',{sensitivity:'base'});
    });
    $filter.empty().append($('<option>', {value:'all', text:`Estado: Todos (${allFiles.length})`}));
    options.forEach(item => $filter.append($('<option>', {value:item.status, text:`${item.label} (${item.count})`})));
    $filter.val(currentValue === 'all' || statuses.has(currentValue) ? currentValue : 'all');
}

function updateSummary(visibleCount) {
    const counts = allFiles.reduce((a,f) => { a[f.status] = (a[f.status] || 0) + 1; return a; }, {});
    $('#toolbarSummary').html(`
        <span class="summary-chip"><strong>${allFiles.length}</strong> diferencias</span>
        <span class="summary-chip"><strong>${visibleCount}</strong> visibles</span>
        <span class="summary-chip"><strong>${selected.size}</strong> seleccionados</span>
    `);
}

function updateView(preserveScroll = false) {
    updateStatusFilter();
    const $results = $('#results');
    const scrollPos = preserveScroll ? $results.scrollTop() : 0;
    const fStatus = $('#filterStatus').val(), fSelection = $('#filterSelection').val(), fName = String($('#filterName').val() || '').toLocaleLowerCase('es');
    let list = allFiles.filter(f => {
        if (fStatus !== 'all' && f.status !== fStatus) return false;
        if (fName && !String(f.path || '').toLocaleLowerCase('es').includes(fName)) return false;
        if (fSelection === 'selected' && !selected.has(f.path)) return false;
        if (fSelection === 'unselected' && selected.has(f.path)) return false;
        return true;
    });
    list.sort((a,b) => {
        const va = String(a?.[sortKey] ?? ''), vb = String(b?.[sortKey] ?? '');
        return va.localeCompare(vb,'es',{numeric:true,sensitivity:'base'}) * (sortAsc ? 1 : -1);
    });

    updateSummary(list.length);
    if (!list.length) {
        $results.html('<div class="empty-state"><div><i class="far fa-folder-open"></i><div>Sin resultados para los filtros actuales.</div></div></div>');
        return;
    }

    const html = list.map(f => {
        const idx = allFiles.indexOf(f);
        let actions = '';
        if (f.status !== 'only_b') actions += `<button class="btn-sm js-copy" data-index="${idx}" data-dir="a_to_b" title="Copiar A hacia B">A → B</button>`;
        if (f.status !== 'only_a') actions += `<button class="btn-sm secondary js-copy" data-index="${idx}" data-dir="b_to_a" title="Copiar B hacia A">B → A</button>`;
        if (f.canDiff && f.pathA && f.pathB) actions += `<button class="btn-sm btn-diff js-diff" data-index="${idx}" title="Comparar"><i class="fas fa-search"></i> Diff</button>`;
        return `<div class="file-row" data-index="${idx}">
            <div style="text-align:center"><input type="checkbox" class="chk" value="${escapeAttr(f.path)}" ${selected.has(f.path)?'checked':''}></div>
            <div class="file-name" title="${escapeAttr(f.path)}">${escapeHtml(f.path)}${f.pathB_Display?`<div style="font-size:10px;color:#aaa">En B: ${escapeHtml(f.pathB_Display)}</div>`:''}</div>
            <div><span class="status-badge status-${escapeAttr(f.status)}">${escapeHtml(f.statusLabel)}</span></div>
            <div>${escapeHtml(f.sizeA)}</div><div>${escapeHtml(f.sizeB)}</div><div>${escapeHtml(f.dateA)}</div><div>${escapeHtml(f.dateB)}</div>
            <div style="display:flex;gap:4px;flex-wrap:wrap">${actions}</div>
        </div>`;
    }).join('');
    $results.html(html);
    if (preserveScroll) $results.scrollTop(scrollPos);
}

$(document).on('click', '.js-copy', function() {
    const f = allFiles[Number($(this).data('index'))]; if (!f) return;
    copy(f.pathA || '', f.pathB || '', String($(this).data('dir')));
});
$(document).on('click', '.js-diff', function() {
    const f = allFiles[Number($(this).data('index'))]; if (f) showDiff(f.pathA, f.pathB);
});

function copy(fileA, fileB, dir) {
    const sourceName = dir === 'a_to_b' ? fileA : fileB;
    if (!sourceName) return showNotification('Sincronización', 'El archivo no existe en el origen elegido.', 'warn');
    const notifId = showNotification('Sincronizando archivo', sourceName, 'info', 0);
    updateNotificationProgress(notifId, `Respaldando destino y verificando ${sourceName}...`, 15, 100);

    run('copy', {file:sourceName, fileA, fileB, direction:dir, pathA:$('#pathA').val(), pathB:$('#pathB').val()}, res => {
        updateNotificationProgress(notifId, `Verificación SHA-256 correcta · ${res.bytes || 0} bytes`, 100, 100);
        setTimeout(() => closeNotification(notifId), 500);
        showNotification('Completado', 'Archivo sincronizado y verificado.', 'success', 4500);
        startScan(true);
    }, true, message => {
        closeNotification(notifId);
        showNotification('No se copió el archivo', message, 'error', 9000);
    });
}

let bulkSyncState = null;
function syncSelected(dir) {
    if (bulkSyncState) return showNotification('Sincronización', 'Ya hay una sincronización masiva en curso.', 'warn');
    if (selected.size === 0) return showNotification('Aviso', 'Nada seleccionado.', 'warn');

    let list = Array.from(selected).map(path => allFiles.find(f => f.path === path)).filter(Boolean);
    list = dir === 'a_to_b' ? list.filter(f => f.status !== 'only_b' && f.pathA) : list.filter(f => f.status !== 'only_a' && f.pathB);
    if (!list.length) return showNotification('Aviso', 'Ningún archivo seleccionado tiene origen en la dirección elegida.', 'warn');
    if (!confirm(`¿Sincronizar ${list.length} archivos seleccionados? Cada destino existente se respaldará y cada copia se verificará.`)) return;

    const wasMonitoring = isMonitoring;
    if (wasMonitoring && monitorInterval) { clearInterval(monitorInterval); monitorInterval = null; }
    const notifId = showNotification('Sincronización masiva', `Preparando ${list.length} archivos...`, 'info', 0);
    bulkSyncState = {cancelled:false, request:null};
    let i = 0, ok = 0, failed = 0;

    const restoreMonitor = () => {
        if (wasMonitoring && isMonitoring && !monitorInterval) {
            monitorInterval = setInterval(() => {
                if ($('#diffModal').is(':visible') || $('#backupModal').is(':visible') || activeScan || bulkSyncState) return;
                startScan(true);
            }, 3000);
        }
    };

    const finish = () => {
        closeNotification(notifId);
        bulkSyncState = null;
        restoreMonitor();
        selected.clear(); triggerSelectionSave();
        startScan(false);
        const type = failed ? 'warn' : 'success';
        showNotification('Sincronización terminada', `${ok} correctos · ${failed} con error · ${list.length} procesados.`, type, 7000);
    };

    const next = () => {
        if (!bulkSyncState || bulkSyncState.cancelled) return finish();
        if (i >= list.length) return finish();
        const f = list[i];
        const sourceName = dir === 'a_to_b' ? f.pathA : f.pathB;
        updateNotificationProgress(notifId, `${i + 1}/${list.length} · ${sourceName}`, i, list.length);
        bulkSyncState.request = run('copy', {file:sourceName, fileA:f.pathA, fileB:f.pathB, direction:dir, pathA:$('#pathA').val(), pathB:$('#pathB').val()}, () => {
            ok++; i++;
            updateNotificationProgress(notifId, `Verificado: ${sourceName}`, i, list.length);
            setTimeout(next, 0);
        }, true, message => {
            failed++; i++;
            showNotification('Archivo omitido', `${sourceName}: ${message}`, 'error', 8000);
            setTimeout(next, 0);
        });
    };
    next();
}
</script>
</body>
</html>