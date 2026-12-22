<?php
if(!isset($skipAuth)){
    $skipAuth = false;
}

$settingsFile = "D:\\Projects\\PHP-CLI\\mywebsite\\localdata\\settings.json";
$globalSettings = startup::loadGlobalSettings($settingsFile);

startup::setTimeZone();
$uri = startup::setupUri();
startup::startSession();
$useruid = startup::setupUseruid();

if(!$skipAuth){
    startup::ensureLogin($useruid);
}

if(!is_string($globalSettings['communicator2']['key'] ?? null) || !is_string($globalSettings['communicator2']['protocol'] ?? null)){
    echo "The website's communicator2 settings are missing, run \"website update " . (int) ($globalSettings['site-index'] ?? 1) . "\" in PHP-CLI";
    exit;
}

//Set commonly used settings to variables
$localDir = $globalSettings["localdir"];
$filesUrl = $globalSettings["filesurl"];

if($globalSettings['verbose-logging'] === true){
    startup::logPing();
}

class startup{
    public static function loadGlobalSettings($settingsFile){
        if(!is_file($settingsFile)){
            echo "Settings file not found";
            exit;
        }
        
        $json = website_json::readFile($settingsFile);

        if(!is_array($json)){
            echo "Failed to read settings file";
            exit;
        }

        return $json;
    }
    public static function setTimeZone(){
        if(date_default_timezone_set("Europe/London") == false){
            mklog("error","Failed to set default time zone",false);
        }
    }
    public static function setupUri(){
        if(isset($_SERVER["HTTP_HOST"]) && isset($_SERVER["REQUEST_URI"])){
            return html::normaliseUrl($_SERVER["REQUEST_URI"]);
        }
        else{
            exit;
        }
    }
    public static function startSession(){
        // Strict: the login cookie is never sent with requests started by other websites, so a link or form elsewhere
        // can't make a logged in browser do things here. HttpOnly: page scripts can't read it.
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Strict',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        ]);
        if(session_start() == false){
            mklog("error","Failed to start a session",false);
        }
    }
    public static function setupUseruid(){
        //Check if user is logged in
        if(isset($_SESSION["useruid"])){
            //Set userid and set loggedIn to true
            return $_SESSION["useruid"];
        }
        return false;
    }
    public static function ensureLogin($useruid){
        if($useruid !== "admin"){
            html::loadurl('/login');
        }
    }
    public static function logPing(){
        $uri = $_SERVER["REQUEST_URI"];
        if(isset($_SERVER['REMOTE_ADDR'])){
            if(
                $uri !== "social/create-post/video/index.php"
            )
            mklog("ping","Request=" . $_SERVER["REMOTE_ADDR"] . "," . $uri,true);
        }
    }
}
/**
 * Saves a log entry in the format the website package's logs collector expects, the same as the other sites it runs:
 * a file <tempdir>/logs/<microtime>-<Type>.txt with the line "2026-12-12_14:03:07:123: Type: where: message".
 * The collector moves each type into its own <logsdir>/<Type>/<year>-<month>.txt.
 * Verbose and ping entries are only saved when verbose-logging is on. An Error also stops the page, as before.
 *
 * @param integer|string $type 0 to 3 for Verbose, General, Warning, Error, or a type name.
 * @param string $message The message.
 */
function mklog(int|string $type, string $message, mixed $unused=null):void{
    global $globalSettings;

    if(is_int($type)){
        $type = ["Verbose","General","Warning","Error"][min(max($type,0),3)];
    }
    else{
        // Older calls here use lower case names, which would otherwise be collected separately from the capitalised ones.
        $type = ["verbose" => "Verbose", "general" => "General", "warning" => "Warning", "error" => "Error"][strtolower($type)] ?? $type;
        if(preg_match('/^\w+$/', $type) !== 1){
            $type = "General";
        }
    }

    if(!in_array(strtolower($type), ["verbose","badping","ping"], true) || !empty($globalSettings['verbose-logging'])){
        $prefix = date("Y-m-d_H:i:s:") . substr((string) floor(microtime(true)*1000), -3) . ": " . $type . ": ";

        // Where it came from: the class, or the page's file.
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        if(isset($trace[1]['class'])){
            $prefix .= $trace[1]['class'] . ": ";
        }
        elseif(isset($trace[0]['file'])){
            $file = str_replace("\\", "/", $trace[0]['file']);
            $root = rtrim(str_replace("\\", "/", (string) ($_SERVER['DOCUMENT_ROOT'] ?? "")), "/");
            $prefix .= (($root !== "" && str_starts_with($file, $root . "/")) ? substr($file, strlen($root) + 1) : basename($file)) . ": ";
        }

        $written = false;
        if(isset($globalSettings["tempdir"]) && is_string($globalSettings["tempdir"])){
            $logsDir = rtrim($globalSettings["tempdir"], "/\\") . DIRECTORY_SEPARATOR . "logs";
            if(!is_dir($logsDir)){
                @mkdir($logsDir, 0777, true);
            }
            $written = @file_put_contents($logsDir . DIRECTORY_SEPARATOR . sprintf("%.4F", microtime(true)) . "-" . $type . ".txt", $prefix . $message . "\n", FILE_APPEND) !== false;
        }

        if(!empty($globalSettings["devmode"]) && (!$written || $type === "Error")){
            echo "<pre>" . esc(($written ? "" : "WRITE_FAIL: ") . $prefix . $message) . "</pre><br>";
        }
    }

    //Exit to the main page on errors when not in development mode
    if($type === "Error"){
        if(empty($globalSettings["devmode"])){
            if(($GLOBALS["uri"] ?? null) === "/"){
                //Exit redirect loop if error is within main page request
                echo "Error with main page";
            }
            else{
                header("Location: /");
            }
        }
        exit;
    }
}
function setSetting(string $settingName, mixed $settingValue, bool $overwrite=false):bool{
    global $globalSettings;

    $settingCodeString = settingEvalString($settingName);
    if($settingCodeString === false){
        return false;
    }

    $settingIsset = eval('return isset($globalSettings' . $settingCodeString . ');');
    $writeSetting = false;
    if($settingIsset){
        if($overwrite){
            $writeSetting = true;
        }
    }
    else{
        $writeSetting = true;
    }

    $successful = false;

    if($writeSetting){

        $evalErr = false;

        eval('
            try{
                unset($globalSettings' . $settingCodeString . ');
                $globalSettings' . $settingCodeString . ' = $settingValue;
            }
            catch(\Error){
                mklog("warning","Unable to set setting in non-array",false);
                $evalErr = true;
            }
        ');

        if($evalErr){
            goto end;
        }

        website_json::writeFile($globalSettings['localdir'] . "/settings.json",$globalSettings,true);

        $successful = true;
    }

    end:
    return $successful;
}
function settingEvalString(string $settingName):string|false{
    $invalidChars = array("'",';',':','\\','(',')');
    foreach($invalidChars as $invalidChar){
        if(strpos($settingName,$invalidChar) !== false){
            mklog('warning','$settingName contained an invalid character: ' . $invalidChar,false);
            return false;
        }
    }

    $settingNames = array();
    if(strpos($settingName,"/") !== false){
        $settingNames = explode("/",$settingName);
    }
    else{
        $settingNames[0] = $settingName;
    }

    $settingCodeString = '';
    foreach($settingNames as $settingNamePart){
        $settingCodeString .= "['" . $settingNamePart . "']";
    }

    return $settingCodeString;
}
/**
 * Runs a PHP-CLI function with arguments, through the website package's website.callFunction (only allowed from this PC).
 *
 * @param string $function A function or static method name, e.g. "mcservers::serverTypeInfo" or "is_file".
 * @param array $args The arguments, in order.
 * @return mixed What the function returned, or false on failure.
 */
function runFunctionWithArgs(string $function, array $args=[]):mixed{
    if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(::[A-Za-z_][A-Za-z0-9_]*)?$/', $function)){
        return false;
    }
    $result = website_communicator2::call("website.callFunction", [$function, array_values($args)], error: $error);
    return $error !== null ? false : $result;
}
/**
 * Runs several PHP-CLI functions at once (see runFunctionWithArgs()), which is quicker than one after another.
 *
 * @param array $calls Any keys => [function, args].
 * @return array The same keys => what each function returned, or false for one that failed.
 */
function runFunctionsWithArgs(array $calls):array{
    $requests = [];
    foreach($calls as $index => [$function, $args]){
        $requests[$index] = ["website.callFunction", [(string) $function, array_values($args ?? [])]];
    }
    $results = website_communicator2::callMany($requests, $errors);
    foreach($results as $index => $result){
        if(($errors[$index] ?? null) !== null){
            $results[$index] = false;
        }
    }
    return $results;
}
/**
 * Makes text safe to put in a page, as an element's text or inside an attribute's quotes.
 */
function esc(mixed $text):string{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
/**
 * Makes a value into a JavaScript value, quoted if it is a string, safe inside a <script> tag.
 * Inside an attribute such as onclick="..." wrap it in esc() too.
 */
function jsString(mixed $value):string{
    $json = json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
    return $json === false ? '""' : $json;
}
/**
 * A server type's name for showing, e.g. NeoForge for neoforge.
 */
function serverTypeName(string $type):string{
    return ['neoforge' => "NeoForge", 'bungeecord' => "BungeeCord"][strtolower($type)] ?? ucfirst($type);
}
function runcommand(string $command):bool{
    return website_communicator2::runCommand($command) === true;
}
/**
 * Runs a package's communicator2 call, <package>.<action>, on this PC's communicator2_server.
 *
 * @return mixed What it returned, or false if it failed (the reason is logged).
 */
function customAction(string $package, string $action, array $args=[]):mixed{
    $result = website_communicator2::call($package . "." . $action, $args, timeout: 900, error: $error);
    return $error !== null ? false : $result;
}
class html{
    public static function fullend(string|false $scriptLink=false){
        html::end($scriptLink);
        if(is_string($scriptLink)){
            $dontCloseScriptTag = true;
        }
        else{
            $dontCloseScriptTag = false;
        }
        html::end2($dontCloseScriptTag);
    }
    public static function fullhead(string $headerId="main", string $pageTitle="", string|false $styleLink=false){
        html::head($styleLink);
        if(is_string($styleLink)){
            $dontCloseStyleTag = true;
        }
        else{
            $dontCloseStyleTag = false;
        }
        html::top($headerId,$pageTitle,$dontCloseStyleTag);
    }
    public static function top(string $headerId="main", string $pageTitle="", bool $dontCloseStyleTag=false){
        $headerData = self::getNavButtons($headerId);
        if(!is_array($headerData)){
            $headerData = [
                "webName" => "My Website",
                "webNameLink" => "/",
                "buttons" => [
                    [
                        "name" => "Home",
                        "link" => "/"
                    ]
                ]
            ];
        }

        if(empty($pageTitle)){
            $pageTitle = $headerData['webName'];
        }

        if(!$dontCloseStyleTag){
            echo '</style>';
        }
    
        echo '
            <title>' . esc($pageTitle) . '</title>
        </head>
        <body data-bs-theme="dark">';
        echo '
            <div id="fileViewer" style="display:none; user-select:none; overflow:hidden; transform:translate(-50%, -50%);">
                <img onclick="fileViewerLoad(lastPaths.pop(), false);" src="' . $GLOBALS['filesUrl'] . '/img/push-arrow-icon.png" style="position:absolute; top:7px; left:20px; height:26px; transform:rotate(180deg); filter:invert(75%); cursor:pointer;">
                <button disabled id="fileViewerSave" onclick="saveFileTextarea();" class="btn btn-success" style="position:absolute; top:5px; left:100px; width:60px; height:30px;"><span style="position:relative; top:-3px;">Save</span></button>
                <div id="fileViewerHandle"></div>
                <div id="filesListClose" onclick="hideFileViewer();">
                    <img src="' . $GLOBALS['filesUrl'] . '/img/window-close.png">
                </div>
                <div id="filesList">
                    
                </div>
                <span id="somewhereOnPlanetEarth" style="position:absolute; font-size:14px; bottom:5px; left:20px;"></span>
            </div>
            <script>
                const fileslistDraggableDiv = document.getElementById("fileViewer");
                const fileslistDragHandle = document.getElementById("fileViewerHandle");
                let fileslistIsDragging = false;
                let fileslistCurrentX;
                let fileslistCurrentY;
                let fileslistInitialX;
                let fileslistInitialY;
                let fileslistXOffset = 0;
                let fileslistYOffset = 0;

                // Mouse Events
                fileslistDragHandle.addEventListener("mousedown", fileslistDragStart);
                document.addEventListener("mousemove", fileslistDrag);
                document.addEventListener("mouseup", fileslistDragEnd);

                // Touch Events
                fileslistDragHandle.addEventListener("touchstart", fileslistTouchStart);
                document.addEventListener("touchmove", fileslistTouchMove);
                document.addEventListener("touchend", fileslistDragEnd);
            </script>
            <!--<div id="fileViewerCover" style="display:none;" onclick="hideFileViewer();"></div>-->
            <div class="wrapper">
                <nav class="navbar navbar-expand-lg bg-body-tertiary">
                    <div class="container-fluid">
                        <a class="navbar-brand" href="' . esc($headerData['webNameLink']) . '">' . esc($headerData['webName']) . '</a>
                        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
                        <div class="collapse navbar-collapse" id="navbarSupportedContent">
                        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                            ';
                            foreach($headerData['buttons'] as $button){
                                if(isset($button['dropdown'])){
                                    echo '
                                        <li class="nav-item dropdown">
                                            <a class="nav-link dropdown-toggle' . (html::isThisCurrentLinkDropdown($button['dropdown']) ? " active" : "") . '" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">' . esc($button['name']) . '</a>
                                            <ul class="dropdown-menu">';
                                                foreach($button['dropdown'] as $dbutton){
                                                    echo '<li><a class="dropdown-item" href="' . esc($dbutton['link']) . '">' . esc($dbutton['name']) . '</a></li>';
                                                }
                                            echo '
                                            </ul>
                                        </li>
                                    ';
                                }
                                else{
                                    echo '<li class="nav-item"><a class="nav-link' . (html::isThisCurrentLink($button['link']) ? " active" : "") . '" href="' . esc($button['link']) . '">' . esc($button['name']) . '</a></li>';
                                }
                            }
                            echo '
                        </ul>
                        ';
                        if(!html::isThisCurrentLink("/search")){
                            echo '
                                <form class="d-flex" role="search" action="/search/" method="get">
                                    <input class="form-control me-2" type="search" name="q" style="min-width:300px;" placeholder="Search" aria-label="Search"/>
                                    <button class="btn btn-outline-success" type="submit">Search</button>
                                </form>
                            ';
                        }
                        echo '
                        </div>
                    </div>
                </nav>
            </div>
            <div class="wrapper" id="main-wrapper">
        ';
    }
    public static function start_empty(){
        echo '
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <style>
                    body {font-family:DejaVu Sans Mono, monospace; font-weight:600; color:white; background-color:#242324;}
                </style>
            </head>
            <body>
        ';
    }
    public static function end_empty(){
        echo '
            </body>
            </html>
        ';
    }
    public static function head(string|false $styleLink=false){
        echo '<!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">
            <link href="' . $GLOBALS['filesUrl'] . '/site.css" rel="stylesheet">
            <script src="' . $GLOBALS['filesUrl'] . '/functions.js"></script>
        ';
        if(is_string($styleLink)){
            echo '<link rel="stylesheet" type="text/css" href="' . $styleLink . '">';
        }
        else{
            echo "<style>";
        }
    }
    public static function end(string|false $scriptLink=false){
        echo '</div>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
        ';
        if(is_string($scriptLink)){
            echo '<script src="' . $scriptLink . '"></script>';
        }
        else{
            echo '<script>';
        }
    }
    public static function end2(bool $dontCloseScriptTag=false){
        if($dontCloseScriptTag !== true){
            echo '</script>';
        }
        echo ' 
            </body>
            </html>
        ';
    }
    public static function blankpage(string $msg){
        echo '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <link rel="shortcut icon" type="image/png" href="' . $GLOBALS['filesUrl'] . 'img/icon.png">
            <style>
                body {font-family:DejaVu Sans Mono, monospace; font-weight:600; color:white; background-color:#242324;}
            </style>
        </head>
        <body>
            <center><h1>' . esc($msg) . '</h1></center>
        </body>
        </html>
        ';
    }
    public static function loadurl(string $url){
        header("Location: " . $url);
        exit;
    }
    public static function encodeInString(mixed $data):string{
        return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
    }
    public static function decodeInString(mixed $data):mixed{
        return json_decode(base64_decode(str_pad(strtr($data, '-_', '+/'), strlen($data) % 4, '=', STR_PAD_RIGHT)),true);
    }
    public static function getNavButtons(string $headerId):array|false{
        if(!preg_match("/^[a-zA-Z0-9-_.]+$/", $headerId)){
            return false;
        }

        if(!is_file($GLOBALS['localDir'] . "/headers/" . $headerId . ".json")){
            return false;
        }

        $data = website_json::readFile($GLOBALS['localDir'] . "/headers/" . $headerId . ".json");
        if(!is_array($data) || !isset($data['webName']) || !is_string($data['webName']) || !isset($data['webNameLink']) || !is_string($data['webNameLink'])){
            return false;
        }

        if(!isset($data['buttons']) || !is_array($data['buttons']) || !array_is_list($data['buttons'])){
            return false;
        }

        foreach($data['buttons'] as $button){
            if(!isset($button['name']) || !is_string($button['name'])){
                return false;
            }

            if(isset($button['link'])){
                if(!is_string($button['link'])){
                    return false;
                }
            }
            elseif(isset($button['dropdown'])){
                if(!is_array($button['dropdown']) || !array_is_list($button['dropdown'])){
                    return false;
                }

                foreach($button['dropdown'] as $dropdownItem){
                    if(!isset($dropdownItem['name']) || !is_string($dropdownItem['name']) || !isset($dropdownItem['link']) || !is_string($dropdownItem['link'])){
                        return false;
                    }
                }
            }
            else{
                return false;
            }
        }

        return $data;
    }
    public static function isThisCurrentLink(string $link):bool{
        global $uri;

        return (strtolower(self::normaliseUrl($uri)) === strtolower(self::normaliseUrl($link)));
    }
    public static function isThisCurrentLinkDropdown(array $dropdown):bool{
        foreach($dropdown as $item){
            if(isset($item['link']) && is_string($item['link'])){
                if(self::isThisCurrentLink($item['link'])){
                    return true;
                }
            }
        }

        return false;
    }
    public static function normaliseUrl(string $url):string{
        $path = parse_url($url, PHP_URL_PATH);
        // Normalize:
        $path = rtrim($path, '/');           // Remove trailing slash
        $path = '/' . ltrim($path, '/');     // Ensure leading slash
        $path = preg_replace('#/+#', '/', $path); // Remove duplicate slashes

        return $path;
    }
}

/**
 * Calls PHP-CLI's communicator2_server from the website, the same way communicator2::call() and communicator2::callMany() do in PHP-CLI,
 * with the same arguments in the same order, so code can move between them unchanged:
 *
 *   $coins = website_communicator2::call("deebee.get", ["default", "users/tom/coins"], error: $error);
 *   $results = website_communicator2::callMany(['coins' => ["deebee.get", ["default", "users/tom/coins"]], ...], $errors);
 *
 * Nothing here throws: on failure a function logs a warning with mklog(), returns null, and puts the reason in $error.
 *
 * Settings, in $globalSettings['communicator2']:
 *   'protocol'   (required) The full path of PHP-CLI's packages/communicator2/protocol.php, loaded the first time a page needs it.
 *   'key'        (required) The communicator2 key as hex: "key" under "communicator2" in PHP-CLI's settings.json.
 *   'name'       What the website calls itself to the server. Default "PHP-CLI_Website".
 *   'ip', 'port' Where calls go when they don't say. Default 127.0.0.1 and 8090.
 *   'persistent' Keep connections open from one page to the next, so most calls skip connecting and the handshake. Default true.
 *                Persistent connections aren't encrypted (the next page couldn't carry on the encryption), which is fine for this PC;
 *                set it to false to talk to a PC whose server requires encryption.
 */
class website_communicator2{
    /** @var array<string, communicator2_connection> Connections used by this page, by address, port and key. */
    private static array $connections = [];

    /**
     * Runs a call and returns what it returned.
     *
     * @param array $args The call's arguments: a list for positional ones, or names => values for named ones.
     * @param string|null $ip The PC, or null for the one in the settings (normally this one).
     * @param int|null $port Null for the one in the settings.
     * @param string|null $key That PC's key (64 hex characters), or null for the one in the settings.
     * @param string|null $error Set to why it failed, or null if it worked.
     * @param float|null $timeout Seconds to wait for the answer: null for 120, 0 for no limit. A call that runs out of time isn't tried again.
     * @return mixed What the call returned, or null if it failed (check $error to tell a failure from a call that returns null).
     */
    public static function call(string $call, array $args=[], ?string $ip=null, ?int $port=null, ?string $key=null, ?string &$error=null, ?float $timeout=null):mixed{
        $error = null;
        $target = self::target($ip, $port, $key, $error);
        if($target === null){
            return self::failed($call, $error);
        }
        [$ip, $port, $key, $id] = $target;

        for($attempt = 1; $attempt <= 2; $attempt++){
            $conn = null;
            $reused = false;
            try{
                [$conn, $reused] = self::connection($id, $ip, $port, $key, $timeout);
                return $conn->call($call, $args);
            }
            catch(communicator2_timeout $e){
                // The answer may still come later, so this connection can't be used again.
                self::drop($id);
                $error = $e->getMessage();
                break;
            }
            catch(communicator2_closed $e){
                self::drop($id);
                $error = $e->getMessage();
                // A connection kept from earlier that turned out to be closed before any of the answer arrived (the server restarted, say)
                // is tried once more on a new one. Nothing can have run, so the call can't run twice.
                if(!$reused || $conn === null || $conn->replyBytes > 0){
                    break;
                }
            }
            catch(Throwable $e){
                $error = $e->getMessage();
                // An error the server sent back leaves the connection fine, anything else might not have.
                if(!($e instanceof communicator2_exception) || $conn === null || !$conn->isIdle()){
                    self::drop($id);
                }
                break;
            }
        }
        return self::failed($call . " on " . $ip . ":" . $port, $error);
    }

    /**
     * Runs many calls at once and returns all their results: calls to the same PC go down one connection without waiting
     * for each answer, and calls to different PCs are sent to all of them before any answers are read.
     *
     * @param array $calls Any keys => [call, args, ip, port, key]. Everything after the call is optional, with the same defaults as call().
     * @param array|null $errors Set to the same keys => why that call failed, or null for each one that worked.
     * @param float|null $timeout Seconds to wait for each PC's answers: null for 120, 0 for no limit.
     * @return array The same keys, in the same order => what each call returned (null for one that failed). One failing doesn't stop the others.
     */
    public static function callMany(array $calls, ?array &$errors=null, ?float $timeout=null):array{
        $results = array_fill_keys(array_keys($calls), null);
        $errors = array_fill_keys(array_keys($calls), null);
        $names = [];

        $groups = [];
        foreach($calls as $index => $entry){
            if(!is_array($entry) || !is_string($entry[0] ?? null) || !is_array($entry[1] ?? []) || !is_string($entry[2] ?? "") || !is_int($entry[3] ?? 0)){
                $errors[$index] = "each call must be [call, args, ip, port, key]";
                continue;
            }
            $target = self::target($entry[2] ?? null, $entry[3] ?? null, $entry[4] ?? null, $errors[$index]);
            if($target === null){
                continue;
            }
            [$ip, $port, $key, $id] = $target;
            $names[$index] = $entry[0] . " on " . $ip . ":" . $port;
            $groups[$id] ??= ['ip' => $ip, 'port' => $port, 'key' => $key, 'calls' => []];
            $groups[$id]['calls'][$index] = [$entry[0], $entry[1] ?? []];
        }

        // Send to every PC before reading any answers, so they all work at the same time.
        $sent = [];
        foreach($groups as $id => $group){
            $sent[$id] = self::sendGroup($id, $group, $timeout);
        }

        foreach($sent as $id => $sending){
            for($attempt = 1; $attempt <= 2; $attempt++){
                if(is_string($sending)){
                    foreach($groups[$id]['calls'] as $index => $call){
                        $errors[$index] = $sending;
                    }
                    break;
                }
                [$conn, $ids, $reused] = $sending;
                $responses = [];
                try{
                    $conn->collectCalls($ids, $responses);
                }
                catch(Throwable $e){
                    self::drop($id);
                    // As with call(): a kept connection that was closed before any answer came is tried once more.
                    if($e instanceof communicator2_closed && $reused && $responses === [] && $conn->replyBytes === 0 && $attempt === 1){
                        $sending = self::sendGroup($id, $groups[$id], $timeout);
                        continue;
                    }
                    foreach($ids as $index => $requestId){
                        if(!isset($responses[$index])){
                            $errors[$index] = $e->getMessage();
                        }
                    }
                }
                foreach($responses as $index => $response){
                    if(!empty($response['ok'])){
                        $results[$index] = $response['result'] ?? null;
                    }
                    else{
                        $errors[$index] = (string) ($response['error'] ?? "the call failed without saying why");
                    }
                }
                break;
            }
        }

        foreach($errors as $index => $error){
            if($error !== null){
                self::failed($names[$index] ?? "call " . $index, $error);
            }
        }
        return $results;
    }

    /**
     * Runs a PHP-CLI command on a PC, like typing it there. The server only allows this from its own PC unless its settings say otherwise.
     *
     * @return bool|string|null Whether it worked (or what it printed, with $returnOutput), or null if it couldn't be run.
     */
    public static function runCommand(string $line, bool $returnOutput=false, ?string $ip=null, ?int $port=null, ?string $key=null, ?string &$error=null, ?float $timeout=null):bool|string|null{
        return self::call($returnOutput ? "cli.commandOutput" : "cli.command", [$line], $ip, $port, $key, $error, $timeout);
    }

    /**
     * Runs a piece of PHP on a PC and returns its value, like the old runfunction(). The server's cli.eval is turned off
     * unless its disabledCalls setting is changed, and only allowed from its own PC: a package's handler is the better way.
     */
    public static function runFunction(string $code, ?string $ip=null, ?int $port=null, ?string $key=null, ?string &$error=null, ?float $timeout=null):mixed{
        return self::call("cli.eval", [$code], $ip, $port, $key, $error, $timeout);
    }

    /** @return array|string [connection, request ids, whether the connection was kept from earlier], or why it couldn't be sent. */
    private static function sendGroup(string $id, array $group, ?float $timeout):array|string{
        for($attempt = 1; $attempt <= 2; $attempt++){
            $conn = null;
            $reused = false;
            try{
                [$conn, $reused] = self::connection($id, $group['ip'], $group['port'], $group['key'], $timeout);
                return [$conn, $conn->sendCalls($group['calls']), $reused];
            }
            catch(Throwable $e){
                self::drop($id);
                if(!($e instanceof communicator2_closed) || !$reused){
                    return $e->getMessage();
                }
            }
        }
        return "couldn't send to " . $group['ip'] . ":" . $group['port'];
    }

    /**
     * This page's connection to a PC, or a new one. With persistent connections, a new one may really be the one an earlier page
     * left open, which then needs no handshake.
     *
     * @return array [communicator2_connection, whether it was kept from earlier]
     */
    private static function connection(string $id, string $ip, int $port, string $key, ?float $timeout):array{
        $conn = self::$connections[$id] ?? null;
        if($conn !== null && !$conn->isIdle()){
            // Something is waiting on a connection that should be quiet, or it was closed: don't use it.
            self::drop($id);
            $conn = null;
        }
        $reused = $conn !== null;
        if($conn === null){
            $settings = self::settings();
            $persistent = ($settings['persistent'] ?? true) !== false;
            $name = is_string($settings['name'] ?? null) && $settings['name'] !== "" ? $settings['name'] : "PHP-CLI_Website";
            $conn = new communicator2_connection($ip, $port, $key, $name, $persistent, 5.0, !$persistent, $timeout);
            $reused = $conn->reused;
            self::$connections[$id] = $conn;
        }
        $conn->setTimeout($timeout);
        return [$conn, $reused];
    }

    /**
     * Fills in the defaults from the settings and loads protocol.php.
     *
     * @return array|null [ip, port, key as bytes, connection id], or null with $error set.
     */
    private static function target(?string $ip, ?int $port, ?string $key, ?string &$error):?array{
        $settings = self::settings();
        if(!class_exists('communicator2_connection', false)){
            $path = $settings['protocol'] ?? null;
            if(!is_string($path) || !is_file($path)){
                $error = "communicator2's protocol.php wasn't found: set 'protocol' in the website's communicator2 settings to its full path";
                return null;
            }
            require_once $path;
        }
        $ip ??= is_string($settings['ip'] ?? null) ? $settings['ip'] : "127.0.0.1";
        $port ??= is_int($settings['port'] ?? null) ? $settings['port'] : 8090;
        $key ??= is_string($settings['key'] ?? null) ? $settings['key'] : "";
        if(strlen($key) === 64 && ctype_xdigit($key)){
            $key = (string) hex2bin($key);
        }
        if(strlen($key) !== 32){
            $error = "no usable key: set 'key' in the website's communicator2 settings to the 64 hex characters of PHP-CLI's communicator2 key";
            return null;
        }
        return [$ip, $port, $key, $ip . ":" . $port . ":" . md5($key)];
    }

    private static function settings():array{
        global $globalSettings;
        return is_array($globalSettings['communicator2'] ?? null) ? $globalSettings['communicator2'] : [];
    }

    private static function drop(string $id):void{
        if(isset(self::$connections[$id])){
            self::$connections[$id]->close();
            unset(self::$connections[$id]);
        }
    }

    private static function failed(string $what, ?string $error):null{
        $message = "Couldn't run " . $what . ": " . ($error ?? "unknown error");
        if(function_exists('mklog')){
            mklog(2, $message);
        }
        else{
            error_log($message);
        }
        return null;
    }
}
class website_json{
    public static function readFile(string $path):mixed{
        if(is_file($path)){
            $json = @file_get_contents($path);
            if($json === false){
                mklog("warning","Failed to read from file: ". $path);
                return false;
            }
            $json = json_decode($json,true);
            if($json === null){
                mklog("warning","Failed to decode json from file: ". $path);
                return false;
            }
            return $json;
        }
        return false;
    }
    public static function writeFile(string $path, mixed $value, bool $overwrite=false):bool{
        $json = json_encode($value,JSON_PRETTY_PRINT);
        if($json === false){
            return false;
        }

        $writeFile = !is_file($path);
    
        if($overwrite === true){
            $writeFile = true;
        }
    
        if($writeFile){
            $dir = dirname($path);
            if($dir !== ""){
                if(is_file($dir)){
                    return false;
                }
                if(!is_dir($dir)){
                    if(!mkdir($dir,0777,true)){
                        return false;
                    }
                }
            }

            return (bool) @file_put_contents($path, $json);
        }
        return false;
    }
}
class website_mcservers{
    public static function validateId($id):bool{
        $valid = false;
        if(strlen($id) === 3 && preg_match("/^[0-9]+$/",$id)){
            $valid = true;
        }
        return $valid;
    }
    public static function serverInfo(string $id):array|false{
        return customAction("mcservers", "serverInfo", [$id]);
    }
    public static function manageSuccess(string $id, string $action, mixed $extra=null):bool{
        $result = self::manage($id, $action, $extra);

        if(!is_array($result) || !isset($result['success']) || !$result['success']){
            return false;
        }

        return true;
    }
    public static function manage(string $id, string $action, mixed $extra=null):array|false{
        if(!self::validateId($id, true)){
            return false;
        }

        return customAction("mcservers", "manage", [$id, $action, $extra]);
    }
}
class website_website{
    public static function sendCommand(string $action, array $sites=[], array $servers=[]):array|false{
        foreach(['sites','servers'] as $thing){
            if(!array_is_list($$thing)){
                return false;
            }
            foreach($$thing as $eeee){
                if(!is_int($eeee)){
                    return false;
                }
            }
        }

        $response = customAction("website", "hosterRun", [$action, $sites, $servers]);

        if(!is_array($response)){
            return false;
        }

        return $response;
    }
    public static function sendCommandBool(string $command, array $sites=[], array $servers=[]):bool{
        $response = self::sendCommand($command, $sites, $servers);
        if(!is_array($response)){
            return false;
        }

        if(!$response['success']){
            if(!isset($response['error']) || empty($response['error'])){
                return false;
            }

            return false;
        }

        return true;
    }
}