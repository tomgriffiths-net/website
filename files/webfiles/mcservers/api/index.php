<?php
// New proxy addresses are added to Cloudflare as aliases of this name in the domain, such as mc.example.com.
const PROXY_DNS_TARGET_PREFIX = "mc.";
$loginRequired = true;
require '../../../localfiles/global.php';

$f = false;
if(isset($_GET["function"])){
    $f = $_GET["function"];
}
if($f === false){
    echo "No function specified";
    exit;
}

$id = false;
if(isset($_GET["id"])){
    if(website_mcservers::validateId($_GET['id'])){
        $id = $_GET['id'];
    }
}
if(!isset($_GET['noid'])){
    if($id === false){
        echo "No server id specified";
        exit;
    }
}

if($f === "listVersions"){
    if(!isset($_GET['type'])){
        echo "Type not set";
        exit;
    }
    if(!isset($_GET['channel'])){
        $_GET['channel'] = null;
    }

    $args = [$_GET['type'], $_GET['channel']];
    if(isset($_GET['min'])){
        $args[] = $_GET['min'];
        // On the update page the current version is included, for newer builds of it.
        $args[] = ($_GET['includemin'] ?? "") === "1";
    }

    $versions = customAction("mcservers", "listVersions", $args);
    if(!is_array($versions) || $versions === []){
        echo '<option value="">' . (is_array($versions) ? "No versions found" : "Failed to get the versions") . '</option>';
        echo '<script>document.getElementById("specialversions").replaceChildren();</script>';
        exit;
    }
    // The update page of a modded server starts on its own version, as mods are made for one Minecraft version.
    $select = isset($_GET['select']) ? (string) $_GET['select'] : null;
    foreach($versions as $version){
        echo '<option value="' . esc($version) . '"' . ((string) $version === $select ? ' selected' : '') . '>' . esc($version) . '</option>';
    }

    echo '<script>updateSpecialVersions(' . jsString($_GET['type']) . ');</script>';
}
elseif($f === "listSpecialVersions"){
    if(!isset($_GET['type'])){
        echo "Type not set";
        exit;
    }
    if(!isset($_GET['version'])){
        echo "Version not set";
        exit;
    }
    if(!isset($_GET['channel'])){
        $_GET['channel'] = null;
    }

    $versions = customAction("mcservers", "listSpecialVersions", [$_GET['type'], $_GET['version'], $_GET['channel']]);
    // The build the type recommends, such as Forge's, is labelled and picked (mcservers 1.39.0).
    $recommended = customAction("mcservers", "recommendedSpecialVersion", [$_GET['type'], $_GET['version']]);
    $recommended = is_string($recommended) || is_int($recommended) ? (string) $recommended : null;

    // On the update page: the server's own Minecraft version lists only its build and newer ones.
    $minBuild = isset($_GET['minbuild'], $_GET['minbuildversion']) && (string) $_GET['minbuildversion'] === (string) $_GET['version'] && (string) $_GET['minbuild'] !== "" ? (string) $_GET['minbuild'] : null;
    foreach(is_array($versions) ? $versions : [] as $version){
        if($minBuild !== null && version_compare((string) $version, $minBuild, '<')){
            continue;
        }
        $isRecommended = $recommended !== null && (string) $version === $recommended;
        echo '<option value="' . esc($version) . '"' . ($isRecommended ? ' selected' : '') . '>' . esc($version) . ($isRecommended ? ' (recommended)' : '') . '</option>';
    }
}
elseif($f === "start_server"){
    website_mcservers::manage($id, "start");
}
elseif($f === "stop_server"){
    website_mcservers::manage($id, "stop");
}
elseif($f === "backup_server"){
    // Backs up now, a running server's players get a 10 second warning first.
    $result = website_mcservers::manage($id, "queueBackup", ['warnSeconds' => 10]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "schedule_backup"){
    $minutes = is_numeric($_GET['minutes'] ?? null) ? (float) $_GET['minutes'] : 0;
    $extra = [
        'delaySeconds' => (int) round(max(0, $minutes) * 60),
        'message' => (string) ($_GET['message'] ?? "")
    ];
    $name = trim((string) ($_GET['name'] ?? ""));
    if($name !== ""){
        $extra['name'] = $name;
    }
    $result = website_mcservers::manage($id, "queueBackup", $extra);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "cancel_backup"){
    $result = website_mcservers::manage($id, "cancelBackup");
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "kill_server_yesiamsure"){
    website_mcservers::manage($id, "kill");
}
elseif($f === "sendCommand"){
    website_mcservers::manage($id, "sendCommand", html::decodeInString($_GET['command']));
}
elseif($f === "serverStats"){
    // since: the console line number this page has shown up to, each page keeps its own so several can show the console at once.
    // Without it no console lines are sent, for pages that only want the state.
    $wantsConsole = isset($_GET['since']) && is_numeric($_GET['since']);
    $result = website_mcservers::manage($id, "getStats", $wantsConsole ? ['since' => (int) $_GET['since']] : ['console' => false]);
    if(!is_array($result) || !isset($result['stats']) || !is_array($result['stats'])){
        echo json_encode(['error' => "Failed to get the server's stats"]);
        exit;
    }
    $stats = $result['stats'];

    if(isset($stats['console']['lines']) && is_array($stats['console']['lines'])){
        $lines = $wantsConsole ? $stats['console']['lines'] : [];
        $stats['consoleCursor'] = $stats['console']['cursor'];
    }
    else{
        // mcservers before 1.26.0 has no console history, only the output since the last request.
        $lines = explode("\n", rtrim((string) ($stats['newoutput'] ?? ""), "\n"));
        $lines = ($lines === [""] || !$wantsConsole) ? [] : $lines;
        $stats['consoleCursor'] = null;
    }

    // The log has player chat in it, so it is shown as text, never as HTML.
    $stats['consoleLines'] = [];
    foreach($lines as $line){
        $line = esc($line);
        $colour = "#bbb";
        if(strpos($line, "MCSM " . $id . "/Info")){
            $colour = "lime";
        }
        elseif(strpos($line, "MCSM " . $id . "/Warning") || strpos($line, "/WARN]")){
            $colour = "yellow";
        }
        elseif(strpos($line, "MCSM " . $id . "/Error") || strpos($line, "/ERROR]") || strpos($line, "/FATAL]")){
            $colour = "#ff5555";
        }
        $stats['consoleLines'][] = '<span style="color:' . $colour . ';">' . $line . '</span>';
    }
    unset($stats['console'], $stats['newoutput']);

    echo json_encode($stats);
}
elseif($f === "serverInfo"){
    echo json_encode(website_mcservers::serverInfo($id));
}
elseif($f === "delete_server"){

    $deleteError = null;
    if(isset($_GET["confirm"])){
        $result = customAction("mcservers", "deleteServerResult", [$id]);
        if(is_array($result) && ($result['success'] ?? false) === true){
            header("Location: /mcservers/list/");
            exit;
        }
        $deleteError = is_array($result) ? (string) ($result['error'] ?? "") : "Failed to contact the server manager, or mcservers is older than 1.39.0";
    }
    if($deleteError !== null || !isset($_GET["confirm"])){
        html::head();
        html::top("mcservers","Delete server");
        $serverInfo = website_mcservers::serverInfo($id);
        $name = is_array($serverInfo) && isset($serverInfo['name']) ? (string) $serverInfo['name'] : "Server " . $id;
        echo '
            <div style="max-width:560px; margin:40px auto; padding:0 12px;">
                <div class="card text-bg-dark border-danger">
                    <div class="card-body">
                        <h4 class="card-title">Delete ' . esc($name) . '?</h4>
                        <p class="text-secondary">Server ' . $id . ' and its worlds will be deleted, this can\'t be undone. Its backups are kept.</p>
                        ' . ($deleteError !== null ? '<div class="alert alert-danger">It couldn\'t be deleted: ' . esc($deleteError !== "" ? $deleteError : "unknown error") . '</div>' : '') . '
                        <div id="loaddiv" class="mb-2"></div>
                        <a class="btn btn-danger" href="/mcservers/api/?function=delete_server&id=' . $id . '&confirm=1" onclick="document.getElementById(\'loaddiv\').textContent = \'Deleting the server...\';">' . ($deleteError !== null ? 'Try again' : 'Delete server ' . $id) . '</a>
                        <a class="btn btn-outline-light ms-1" href="/mcservers/manager/?setPage=actions&id=' . $id . '">Cancel</a>
                    </div>
                </div>
            </div>
        ';

        html::end();
        html::end2();
    }
}
elseif($f === "createServer"){
    $data = html::decodeInString($_GET['data']);
    if(!is_array($data)){
        echo "Invalid data";
        exit;
    }

    $version = [
        'type' => $data['type'],
        'version' => $data['version'],
        'specialVersion' => $data['specialversion']
    ];

    $serverData = [
        'name' => $data['name'],
        'run' => [
            'maxMem' => (int) $data['maxMem'],
            'minMem' => (int) $data['minMem'],
            'hideGui' => ($data['hideGui'] === "true"),
            'stopCommand' => $data['stopCommand']
        ],
        'abilities' => [
            'mods' => ($data['mods'] === "true"),
            'plugins' => ($data['plugins'] === "true"),
            'datapacks' => ($data['datapacks'] === "true"),
            'resourcepacks' => ($data['resourcepacks'] === "true"),
        ],
        'spec' => [
            'hasRcon' => ($data['hasRcon'] === "true")
        ]
    ];

    // The main PC picks an id no PC uses, and makes the server on the PC chosen.
    $node = is_string($data['node'] ?? null) && preg_match('/^[a-z0-9_-]{0,32}$/', $data['node']) === 1 ? $data['node'] : "";
    $server = customAction("mcservers", "createServerOn", [$node, $version, $serverData]);
    if(is_string($server) && website_mcservers::validateId($server)){
        // Forge and NeoForge are made in the background, the create page shows how it is going (or goes to the server once it's made).
        echo '
            <script>window.location.href = "/mcservers/manager/create/?creating=' . $server . '";</script>
        ';
    }
    else{
        echo '
            <p>Failed to create server.</p>
        ';
    }
}
elseif($f === "updateServer"){
    if(!isset($_GET['version'])){
        echo "Version not set";
        exit;
    }
    if(!isset($_GET['specialversion'])){
        echo "Special Version not set";
        exit;
    }

    if($_GET['version'] === "" || $_GET['specialversion'] === ""){
        echo "Pick a version and a minor version to update to";
        exit;
    }

    $version = [
        'version' => $_GET['version'],
        'specialVersion' => $_GET['specialversion'],
    ];

    if(customAction("mcservers", "updateServer", [$id, $version])){
        echo '
            Updated!
            <script>
                setTimeout(() => {
                    window.location.href = "/mcservers/manager/?setPage=home&id=' . $id . '";
                }, 2000);
            </script>
        ';
    }
    else{
        echo "Failed to update server to version " . esc($_GET['version'] . (!empty($_GET['specialversion']) ? "/" . $_GET['specialversion'] : ""));
    }
}
elseif($f === "manager_page_home"){
    echo '
        <div id="homepage">
            <div id="homepage_mainServerStats">
                <div id="homepage_mainServerUsageBars">
                    <div class="usageRow">
                        <span class="usageLabel">CPU</span>
                        <div class="progress usageProgress"><div class="progress-bar bg-success" id="servercpuusage" style="width:0%"></div></div>
                        <span class="usageValue" id="servercputext">0%</span>
                    </div>
                    <div class="usageRow">
                        <span class="usageLabel">Memory</span>
                        <div class="progress usageProgress"><div class="progress-bar bg-success" id="servermemoryusage" style="width:0%"></div></div>
                        <span class="usageValue" id="servermemorytext">0 MB</span>
                    </div>
                </div>
                <div id="homepage_mainStateButtonDiv">
                    <button onclick="changeState(); this.blur()" class="btn btn-secondary" disabled id="statebutton">Loading...</button>
                </div>
            </div>

            <div id="homepage_actions">
                <button disabled id="homepage_backupButton" onclick="backupServer(); this.blur();" class="btn btn-primary">Backup now</button>
                <button disabled id="homepage_scheduleBackupButton" onclick="openScheduleBackup(); this.blur();" class="btn btn-outline-primary">Schedule backup</button>
                <button disabled id="homepage_killButton" onclick="killServer(); this.blur();" class="btn btn-danger">Kill</button>
                <span id="homepage_backupStatus"></span>
                <button id="homepage_cancelBackupButton" onclick="cancelBackup(); this.blur();" class="btn btn-sm btn-outline-secondary" style="display:none;">Cancel backup</button>
            </div>

            <div id="homepage_console">
                <div id="homepage_eventLog">
                    <div id="homepage_eventLogText"></div>
                </div>
                <div id="homepage_commandBar">
                    <span id="homepage_commandPrompt">&gt;</span>
                    <input id="homepage_commandInput" type="text" autocomplete="off" spellcheck="false" placeholder="Server not running" disabled onkeydown="commandKeyDown(event);">
                    <button disabled id="homepage_commandButton" onclick="sendCommand();" class="btn btn-sm btn-success">Send</button>
                </div>
            </div>
        </div>

        <div class="modal fade" id="scheduleBackupModal" tabindex="-1" aria-labelledby="scheduleBackupTitle" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="scheduleBackupTitle">Schedule a backup</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label" for="scheduleBackupMinutes">Back up in</label>
                        <div class="input-group mb-3">
                            <input id="scheduleBackupMinutes" type="number" class="form-control" min="0" max="10080" step="1" value="5" oninput="scheduleBackupMinutesChanged();">
                            <span class="input-group-text">minutes</span>
                        </div>
                        <label class="form-label" for="scheduleBackupMessage">Message to players <span class="text-secondary">(optional)</span></label>
                        <input id="scheduleBackupMessage" type="text" class="form-control mb-1" maxlength="200" placeholder="The server is restarting for a backup in 5 minutes">
                        <div class="form-text mb-3">Sent when the backup is scheduled if the server is running, or when it starts. Players also get reminders at 30, 10, 5 and 1 minutes and 10 seconds before it stops.</div>
                        <label class="form-label" for="scheduleBackupName">Backup name <span class="text-secondary">(optional)</span></label>
                        <input id="scheduleBackupName" type="text" class="form-control mb-1" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9_\-]*" placeholder="manual-date_time">
                        <div class="form-text">Letters, numbers, - and _. A backup with the same name is replaced.</div>
                        <div id="scheduleBackupError" class="text-danger mt-2"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary" onclick="submitScheduleBackup();">Schedule</button>
                    </div>
                </div>
            </div>
        </div>
        <script>consoleCursor = 0; consoleGeneration++;</script>
    ';
}
elseif($f === "manager_page_proxy"){
    $result = website_mcservers::manage($id, "proxyRoutes");
    // With the cloudflare_api package set up, new addresses in its domain can be added to its DNS.
    $cloudflareZone = customAction("cloudflare_api", "zone", []);
    $bindPort = is_array($result) && preg_match('/:(\d+)$/', (string) ($result['routes']['bind'] ?? ""), $m) === 1 ? (int) $m[1] : 25565;
    $cloudflare = is_string($cloudflareZone) && $cloudflareZone !== "" ? ['zone' => $cloudflareZone, 'target' => PROXY_DNS_TARGET_PREFIX . $cloudflareZone, 'port' => $bindPort] : null;
    if(!is_array($result) || empty($result['success'])){
        echo '<p>' . esc(is_array($result) ? $result['error'] : "Failed to contact the server manager") . '</p>';
        exit;
    }
    $routes = $result['routes'];
    if(!isset($routes['try'])){
        echo '<p>This page needs mcservers 1.28.0 or newer.</p>';
        exit;
    }

    // The servers a route can use: mcservers servers that aren't proxies, then entries in velocity.toml that aren't mcservers servers.
    $servers = [];
    $states = customAction("mcservers", "getManagerStates", [true]);
    // Servers on other PCs are reached over the network.
    $proxyNode = is_array($states) ? (string) ($states[$id]['node'] ?? "") : "";
    $otherPcs = false;
    foreach(is_array($states) ? $states : [] as $serverId => $info){
        $serverId = (string) $serverId;
        $node = (string) ($info['node'] ?? "");
        if($serverId !== $id && ($info['type'] ?? "") !== "velocity"){
            $where = $node === $proxyNode ? "" : ", on " . ($node === "" ? "the main PC" : $node);
            $otherPcs = $otherPcs || $where !== "";
            $servers[] = ['ref' => $serverId, 'node' => $node, 'label' => $serverId . " - " . ($info['name'] ?? "Server " . $serverId) . " (" . serverTypeName((string) ($info['type'] ?? "unknown")) . $where . ")"];
        }
    }
    foreach($routes['servers'] as $name => $address){
        if($routes['serverIds'][$name] === null){
            $servers[] = ['ref' => (string) $name, 'node' => $proxyNode, 'label' => $name . " (" . $address . ", not an mcservers server)"];
        }
    }

    $ref = fn($name) => (string) ($routes['serverIds'][$name] ?? $name);
    $used = [];
    $routeData = [];
    foreach($routes['routes'] as $route){
        $routeData[] = ['hostname' => $route['hostname'], 'servers' => array_map($ref, $route['servers'])];
        foreach($route['servers'] as $name){
            $used[$name] = true;
        }
    }
    foreach($routes['try'] as $name){
        $used[$name] = true;
    }
    $others = [];
    foreach($routes['servers'] as $name => $address){
        if(!isset($used[$name])){
            $others[] = ['name' => (string) $name, 'address' => $address];
        }
    }

    echo '
        <div id="proxyPage">
            <h4>Routes</h4>
            <p class="text-secondary">Players are sent to a server depending on the address they connect with. The servers are tried in order: if one isn\'t running or turns the player away (such as with its whitelist), the next one is tried. Each address needs a DNS record pointing at this computer.</p>
            <table class="table table-dark table-sm align-middle" id="proxyRoutesTable">
                <thead><tr><th>Address players connect with</th><th>Servers, tried in order</th><th></th></tr></thead>
                <tbody id="proxyRoutesRows"></tbody>
            </table>
            <button class="btn btn-sm btn-outline-light" onclick="addProxyRoute();">Add route</button>

            <h5 class="mt-4">Default servers</h5>
            <p class="text-secondary mb-2">Where players connecting with any other address, such as this computer\'s IP address, are sent, tried in order. Players who are kicked from a server (such as when it stops) are also moved to these.</p>
            <div id="proxyDefault"></div>

            <p class="text-secondary mt-2 mb-0">Which players can join each server is set on the <a class="text-light" href="/mcservers/whitelist/">Whitelists</a> page.</p>
            ' . ($otherPcs ? '<p class="text-secondary small mt-2 mb-0">Servers on other PCs are reached over your network, so they listen on it rather than only on their own PC. Players who connect to one directly are turned away as they don\'t have the forwarding secret, as long as you don\'t forward its port on your router.</p>' : '') . '

            <div id="proxyOthers" class="mt-4"></div>

            <div class="mt-4">
                <button class="btn btn-success" id="proxySaveButton" onclick="saveProxyRoutes();">Save routes</button>
                <div id="proxySaveResult" class="mt-2"></div>
            </div>

            <hr>
            <h4>Setup checks <button class="btn btn-sm btn-outline-light ms-2" onclick="loadProxyChecks();">Check again</button></h4>
            <p class="text-secondary">Checks the proxy and the servers its routes use are set up to work together.</p>
            <div id="proxyChecks">Checking...</div>
        </div>
        <script>proxyPageInit(' . jsString(['proxyId' => $id, 'proxyNode' => $proxyNode, 'bind' => $routes['bind'], 'servers' => $servers, 'routes' => $routeData, 'default' => array_map($ref, $routes['try']), 'others' => $others, 'cloudflare' => $cloudflare]) . ');</script>
    ';
}
elseif($f === "proxy_save_routes"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data) || !is_array($data['routes'] ?? null)){
        echo json_encode(['success' => false, 'error' => "No routes were sent"]);
        exit;
    }
    $routes = [];
    foreach($data['routes'] as $route){
        if(is_array($route)){
            $routes[] = ['hostname' => (string) ($route['hostname'] ?? ""), 'servers' => array_values(array_filter(is_array($route['servers'] ?? null) ? $route['servers'] : [], 'is_string'))];
        }
    }
    $default = array_values(array_filter(is_array($data['default'] ?? null) ? $data['default'] : [], 'is_string'));
    $keep = array_values(array_filter(is_array($data['keep'] ?? null) ? $data['keep'] : [], 'is_string'));

    $result = website_mcservers::manage($id, "proxySaveRoutes", ['routes' => $routes, 'default' => $default, 'keep' => $keep]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "proxy_checks"){
    $result = website_mcservers::manage($id, "proxyChecks");
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "proxy_fix"){
    $result = website_mcservers::manage($id, "proxyFix", ['fix' => (string) ($_GET['fix'] ?? ""), 'server' => (string) ($_GET['server'] ?? "")]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "whitelist_data"){
    $whitelists = customAction("mcservers", "whitelists", []);
    if(!is_array($whitelists)){
        echo json_encode(['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.28.0"]);
        exit;
    }
    $states = customAction("mcservers", "getManagerStates", [false]);
    $servers = [];
    foreach($whitelists as $serverId => $whitelist){
        $servers[] = [
            'id' => (string) $serverId,
            'name' => (string) $whitelist['name'],
            'type' => (string) $whitelist['type'],
            'kind' => (string) $whitelist['kind'],
            'enabled' => $whitelist['enabled'],
            'state' => is_array($states) ? (string) ($states[$serverId]['state'] ?? "stopped") : "unknown",
            'node' => (string) ($whitelist['node'] ?? ""),
            'players' => $whitelist['players']
        ];
    }
    echo json_encode(['success' => true, 'servers' => $servers]);
}
elseif($f === "whitelist_lookup"){
    $result = customAction("mcservers", "lookupPlayer", [(string) ($_GET['player'] ?? "")]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "whitelist_set_player"){
    // Puts a player on exactly the servers given, taking them off the others.
    $data = json_decode((string) file_get_contents('php://input'), true);
    $uuid = is_array($data) && is_string($data['uuid'] ?? null) ? $data['uuid'] : "";
    $name = is_array($data) && is_string($data['name'] ?? null) ? $data['name'] : "";
    $wanted = is_array($data) && is_array($data['servers'] ?? null) ? array_values(array_filter($data['servers'], fn($s) => is_string($s) && website_mcservers::validateId($s))) : null;
    if($uuid === "" || preg_match('/^[A-Za-z0-9_]{1,16}$/', $name) !== 1 || $wanted === null){
        echo json_encode(['success' => false, 'error' => "A player and a list of servers are needed"]);
        exit;
    }
    $whitelists = customAction("mcservers", "whitelists", []);
    if(!is_array($whitelists)){
        echo json_encode(['success' => false, 'error' => "Failed to contact the server manager"]);
        exit;
    }
    $plainUuid = strtolower(str_replace("-", "", $uuid));

    $results = [];
    $errors = [];
    foreach($whitelists as $serverId => $whitelist){
        $serverId = (string) $serverId;
        $entry = null;
        foreach($whitelist['players'] as $player){
            if(str_replace("-", "", $player['uuid']) === $plainUuid){
                $entry = $player;
            }
        }
        $want = in_array($serverId, $wanted, true);
        if($want && ($entry === null || $entry['name'] !== $name)){
            $extra = ['add' => [['uuid' => $uuid, 'name' => $name]]];
        }
        elseif(!$want && $entry !== null){
            $extra = ['remove' => [$uuid]];
        }
        else{
            continue;
        }
        $result = website_mcservers::manage($serverId, "whitelistSet", $extra);
        if(!is_array($result) || empty($result['success'])){
            $errors[] = "Server " . $serverId . ": " . (is_array($result) ? (string) ($result['error'] ?? "unknown error") : "failed to contact the server manager");
            continue;
        }
        $results[$serverId] = ['added' => isset($extra['add']), 'reloaded' => !empty($result['reloaded'])];
    }
    echo json_encode(['success' => $errors === [], 'error' => implode("; ", $errors), 'changed' => $results]);
}
elseif($f === "whitelist_enable"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    $serverId = is_array($data) && is_string($data['server'] ?? null) ? $data['server'] : "";
    if(!website_mcservers::validateId($serverId) || !is_bool($data['enabled'] ?? null)){
        echo json_encode(['success' => false, 'error' => "A server and whether its whitelist is on are needed"]);
        exit;
    }
    $result = website_mcservers::manage($serverId, "whitelistSet", ['enabled' => $data['enabled']]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "manager_page_backups"){
    $overview = customAction("mcservers", "backupOverview", [$id]);
    if(!is_array($overview)){
        echo '<p>Failed to read the backups. This page needs mcservers 1.29.0 or newer.</p>';
        exit;
    }
    echo '
        <div id="backupPage">
            <h4>Automatic backups</h4>
            <p class="text-secondary">A running server is stopped for its backup and started again afterwards. Only automatic backups are ever deleted, backups made by hand are kept until you delete them.</p>
            <div id="backupSettings"></div>
            <div class="mt-3">
                <button class="btn btn-success" id="backupSaveButton" onclick="saveBackupSettings();">Save</button>
                <span id="backupSaveResult" class="ms-2"></span>
            </div>

            <hr>
            <h4>Backups</h4>
            <p class="text-secondary">To back up now or at a set time, use the buttons on the Home page. Backups on this PC can be restored, which replaces the server\'s files with the backup\'s.</p>
            <div id="restoreStatus" class="mb-3" hidden></div>
            <div id="backupList"></div>
        </div>
        <script>backupPageInit(' . jsString($overview) . ');</script>
    ';
}
elseif($f === "manager_page_players"){
    // Who is online, asked for only while this page is open (see playersPageInit()).
    echo '
        <div id="playersPage">
            <div class="d-flex align-items-center mb-1">
                <h4 class="mb-0 me-auto">Players</h4>
                <span id="playersUpdated" class="small text-secondary"></span>
            </div>
            <p id="playersSummary" class="text-secondary">Asking the server who is online...</p>
            <div id="playersStatus" class="mb-2" hidden></div>
            <div id="playersList"></div>
        </div>
        <script>playersPageInit();</script>
    ';
}
elseif($f === "players"){
    $result = website_mcservers::manage($id, "players");
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.41.0"]);
}
elseif($f === "player_kick" || $f === "player_send" || $f === "player_unwhitelist"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data) || !is_string($data['name'] ?? null)){
        echo json_encode(['success' => false, 'error' => "No player was chosen"]);
        exit;
    }
    if($f === "player_kick"){
        $result = website_mcservers::manage($id, "kickPlayer", ['name' => $data['name'], 'reason' => (string) ($data['reason'] ?? "")]);
    }
    elseif($f === "player_send"){
        $result = website_mcservers::manage($id, "sendPlayer", ['name' => $data['name'], 'server' => (string) ($data['server'] ?? "")]);
    }
    else{
        if(!is_string($data['uuid'] ?? null)){
            echo json_encode(['success' => false, 'error' => "That player isn't on the whitelist"]);
            exit;
        }
        $result = website_mcservers::manage($id, "whitelistSet", ['remove' => [$data['uuid']]]);
    }
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.41.0"]);
}
elseif($f === "backup_delete" || $f === "backup_storage"){
    // Deleting a backup, or making it online-only or kept on the PC when it is in OneDrive.
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data) || !is_string($data['backup'] ?? null)){
        echo json_encode(['success' => false, 'error' => "No backup was chosen"]);
        exit;
    }
    $result = $f === "backup_delete"
        ? customAction("mcservers", "deleteBackup", [$id, $data['backup']])
        : customAction("mcservers", "setBackupStorage", [$id, $data['backup'], (string) ($data['where'] ?? "")]);
    if(!is_array($result)){
        echo json_encode(['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.35.0"]);
        exit;
    }
    $result['overview'] = customAction("mcservers", "backupOverview", [$id]);
    echo json_encode($result);
}
elseif($f === "restore_backup"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data) || !is_string($data['backup'] ?? null)){
        echo json_encode(['success' => false, 'error' => "No backup was chosen"]);
        exit;
    }
    $result = website_mcservers::manage($id, "queueRestore", ['backup' => $data['backup'], 'backupFirst' => ($data['backupFirst'] ?? true) !== false, 'keepBackup' => ($data['keepBackup'] ?? true) !== false]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.34.0"]);
}
elseif($f === "retired_servers"){
    $list = customAction("mcservers", "listRetiredServers", []);
    echo json_encode(is_array($list) ? ['success' => true, 'servers' => $list] : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.39.0"]);
}
elseif($f === "retired_delete_backups" || $f === "retired_free"){
    // A deleted server's id: deleting its backups, or letting a new server have the id again (refused while it has backups).
    $data = json_decode((string) file_get_contents('php://input'), true);
    $retiredId = is_array($data) && is_string($data['id'] ?? null) && website_mcservers::validateId($data['id']) ? $data['id'] : null;
    if($retiredId === null){
        echo json_encode(['success' => false, 'error' => "Invalid server id"]);
        exit;
    }
    $result = customAction("mcservers", $f === "retired_free" ? "freeRetiredId" : "deleteRetiredBackups", [$retiredId]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "creation_status"){
    // How making a server in the background is going, see the create page.
    $status = customAction("mcservers", "creationStatus", [$id]);
    echo json_encode(is_array($status) ? $status : ['status' => "unknown", 'error' => "Failed to contact the server manager, or mcservers is older than 1.39.0"]);
}
elseif($f === "update_queue"){
    // Updates the server in the background, see the queueUpdate action of mcservers 1.38.0.
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data) || !is_string($data['version'] ?? null) || $data['version'] === ""){
        echo json_encode(['success' => false, 'error' => "Pick a version to update to"]);
        exit;
    }
    $extra = ['version' => $data['version'], 'backupFirst' => ($data['backupFirst'] ?? true) !== false];
    if(is_string($data['specialVersion'] ?? null) && $data['specialVersion'] !== ""){
        $extra['specialVersion'] = $data['specialVersion'];
    }
    $result = website_mcservers::manage($id, "queueUpdate", $extra);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.38.0"]);
}
elseif($f === "backup_status"){
    // How a backup, restart or restore of the server is going, with its backups for showing them again once a restore has finished.
    $result = website_mcservers::manage($id, "backupStatus");
    if(!is_array($result)){
        echo json_encode(['success' => false, 'error' => "Failed to contact the server manager"]);
        exit;
    }
    if(isset($_GET['overview'])){
        $result['overview'] = customAction("mcservers", "backupOverview", [$id]);
    }
    echo json_encode($result);
}
elseif($f === "backup_settings_save"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data)){
        echo json_encode(['success' => false, 'error' => "No settings were sent"]);
        exit;
    }
    $changes = [];
    foreach(['enabled', 'time', 'days', 'keep', 'maxSizeGB', 'skipIfUnused', 'warnPlayersMinutes', 'onlineOnly', 'onlineOnlyAfterHours'] as $key){
        if(array_key_exists($key, $data)){
            $changes[$key] = $data[$key];
        }
    }
    $result = customAction("mcservers", "setAutoBackupSettings", [$id, $changes]);
    if(!is_array($result)){
        echo json_encode(['success' => false, 'error' => "Failed to contact the server manager"]);
        exit;
    }
    if($result['success']){
        $result['overview'] = customAction("mcservers", "backupOverview", [$id]);
    }
    echo json_encode($result);
}
elseif($f === "proxy_dns_status"){
    // What Cloudflare has for proxy addresses, for offering to add them.
    $data = json_decode((string) file_get_contents('php://input'), true);
    $hostnames = is_array($data) && is_array($data['hostnames'] ?? null) ? array_slice(array_values(array_filter($data['hostnames'], 'is_string')), 0, 50) : [];
    $zone = customAction("cloudflare_api", "zone", []);
    if(!is_string($zone) || $zone === ""){
        echo json_encode(['success' => false, 'error' => "Cloudflare isn't set up on the computer running the servers (the cloudflare_api package)"]);
        exit;
    }
    $target = PROXY_DNS_TARGET_PREFIX . $zone;
    $statuses = [];
    foreach($hostnames as $hostname){
        $hostname = strtolower(trim($hostname, ". \t"));
        $status = customAction("cloudflare_api", "hostnameStatus", [$hostname, $target]);
        $statuses[] = ['hostname' => $hostname] + (is_array($status) ? $status : ['success' => false, 'error' => "Failed to contact the server manager"]);
    }
    echo json_encode(['success' => true, 'zone' => $zone, 'target' => $target, 'statuses' => $statuses]);
}
elseif($f === "proxy_dns_add"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    $hostname = is_array($data) && is_string($data['hostname'] ?? null) ? strtolower(trim($data['hostname'], ". \t")) : "";
    $zone = customAction("cloudflare_api", "zone", []);
    if($hostname === "" || !is_string($zone) || $zone === ""){
        echo json_encode(['success' => false, 'error' => $hostname === "" ? "No address was given" : "Cloudflare isn't set up"]);
        exit;
    }
    // Players need an SRV record for the port if the proxy isn't on Minecraft's default port.
    $routes = website_mcservers::manage($id, "proxyRoutes");
    $port = is_array($routes) && preg_match('/:(\d+)$/', (string) ($routes['routes']['bind'] ?? ""), $m) === 1 ? (int) $m[1] : 25565;
    $result = customAction("cloudflare_api", "addHostnameAlias", [$hostname, PROXY_DNS_TARGET_PREFIX . $zone, $port, 25565, "minecraft"]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "list_status"){
    // The servers list asks for this every few seconds.
    $states = customAction("mcservers", "getManagerStates", [false]);
    $memory = customAction("mcservers", "memoryOverview", []);
    $out = ['states' => [], 'nodes' => [], 'memory' => is_array($memory) ? $memory : null];
    foreach(is_array($states) ? $states : [] as $serverId => $info){
        $out['states'][(string) $serverId] = (string) ($info['state'] ?? "");
        $out['nodes'][(string) $serverId] = (string) ($info['node'] ?? "");
    }
    echo json_encode($out);
}
elseif($f === "manager_page_settings"){
    $settings = customAction("mcservers", "commonSettings", [$id]);
    $serverInfo = website_mcservers::serverInfo($id);
    if(!is_array($settings)){
        echo '<div class="mcsPage"><h4>Settings</h4><div class="alert alert-danger">The settings couldn\'t be read. This page needs mcservers 1.31.0 or newer.</div></div>';
        exit;
    }
    $settings['hasProperties'] = is_array($serverInfo) && ($serverInfo['spec']['hasPropertiesFile'] ?? false) === true;
    echo '
        <div class="mcsPage" id="settingsPage">
            <div class="d-flex align-items-center gap-2 mb-1">
                <h4 class="mb-0">Settings</h4>
                ' . ($settings['hasProperties'] ? '<button class="btn btn-sm btn-outline-secondary ms-auto" onclick="setContentPage(\'runtime_serverproperties\');">All server.properties settings</button>' : '') . '
            </div>
            <p class="text-secondary">The main settings of this server. A running server uses most of them after it restarts, you\'ll be offered a restart when you save.</p>
            <div id="settingsMissing"></div>
            <div id="settingsGroups"></div>
            <div class="settingsSaveBar">
                <button class="btn btn-success" id="settingsSaveButton" onclick="saveSettings();">Save</button>
                <span id="settingsSaveResult" class="ms-2"></span>
            </div>
        </div>
        <script>settingsPageInit(' . jsString($settings) . ');</script>
    ';
}
elseif($f === "settings_save"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data) || !is_array($data['changes'] ?? null)){
        echo json_encode(['success' => false, 'error' => "No settings were sent"]);
        exit;
    }
    $result = website_mcservers::manage($id, "setSettings", $data['changes']);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "nodes_list"){
    $nodes = customAction("mcservers", "listNodes", []);
    echo json_encode(is_array($nodes) ? ['success' => true, 'nodes' => $nodes] : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.31.0"]);
}
elseif($f === "node_save"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    if(!is_array($data)){
        echo json_encode(['success' => false, 'error' => "Nothing was sent"]);
        exit;
    }
    $result = customAction("mcservers", "saveNode", [(string) ($data['name'] ?? ""), (string) ($data['address'] ?? ""), (int) ($data['port'] ?? 0), (string) ($data['password'] ?? "")]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "node_remove"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    $result = customAction("mcservers", "removeNode", [is_array($data) ? (string) ($data['name'] ?? "") : ""]);
    echo json_encode(['success' => $result === true, 'error' => $result === true ? "" : "It couldn't be removed"]);
}
elseif($f === "restart_server"){
    // Restarts the server, players get a 10 second warning.
    $result = website_mcservers::manage($id, "queueRestart", ['warnSeconds' => 10]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "manager_page_runtime"){
    $serverInfo = website_mcservers::serverInfo($id);
    $runCommand = customAction("mcservers", "whatIsTheStartCommand", [$id]);
    echo '
        <div class="mcsPage">
            <h4>Run</h4>
            <p class="text-secondary">How the server is started. The memory, port and other main settings are on the <a href="#" class="link-light" onclick="setContentPage(\'settings\'); return false;">Settings</a> page.</p>
            <div class="mcsCard">
                <div class="d-flex align-items-center mb-2">
                    <h6 class="mb-0">Start command</h6>
                    <button class="btn btn-sm btn-outline-light ms-auto" onclick="copyText(document.getElementById(\'runCommand\').textContent, this);"><i class="bi bi-clipboard"></i> Copy</button>
                </div>
                <pre class="mcsCode mb-0" id="runCommand">' . (is_string($runCommand) ? esc($runCommand) : "The start command couldn't be read.") . '</pre>
            </div>
    ';
    if(is_array($serverInfo) && ($serverInfo['spec']['hasPropertiesFile'] ?? false) === true){
        echo '
            <div class="mcsCard d-flex align-items-center gap-3">
                <div>
                    <h6 class="mb-1">server.properties</h6>
                    <div class="text-secondary small">Every one of Minecraft\'s settings for this server.</div>
                </div>
                <button class="btn btn-primary ms-auto" onclick="setContentPage(\'runtime_serverproperties\');">Edit server.properties</button>
            </div>
        ';
    }
    echo '</div>';
}
elseif($f === "manager_page_runtime_serverproperties"){
    $propertiesSpec = customAction("mcservers", "serverPropertiesFileInfo");
    $serverProperties = customAction("mcservers", "parseServerPropertiesFile", [$id]);
    if(!is_array($serverProperties)){
        echo '<div class="mcsPage"><h4>server.properties</h4><div class="alert alert-secondary">server.properties couldn\'t be read. Minecraft makes it the first time the server starts.</div></div>';
        exit;
    }
    if(!is_array($propertiesSpec)){
        $propertiesSpec = [];
    }
    echo '
        <div class="mcsPage">
            <div class="d-flex align-items-center gap-2 mb-1">
                <h4 class="mb-0">server.properties</h4>
                <button class="btn btn-sm btn-outline-secondary ms-auto" onclick="setContentPage(\'settings\');"><i class="bi bi-sliders"></i> Main settings</button>
            </div>
            <p class="text-secondary">All of Minecraft\'s settings for this server. A running server uses changes after it restarts.</p>
            ' . (isset($_GET['applied']) ? '<div class="alert alert-success py-2">Saved.</div>' : '') . '
            <input type="search" class="form-control form-control-sm mb-2" id="propertiesFilter" placeholder="Filter settings" style="max-width:300px;" oninput="filterProperties(this.value);">
            <form action="/mcservers/api/?function=manager_runtime_serverproperties_submit&id=' . $id . '" method="post">
            <table class="table table-dark table-sm align-middle propertiesTable">
                <thead><tr><th>Setting</th><th>Value</th><th class="text-secondary fw-normal">Default</th></tr></thead>
                <tbody>
    ';
    foreach($serverProperties as $propertyName => $propertyValue){
        $propertyName = (string) $propertyName;
        $propertyValue = (string) $propertyValue;
        $spec = $propertiesSpec[$propertyName] ?? null;
        echo '<tr class="propertyRow" data-name="' . esc($propertyName) . '"><td class="propertyName"><code>' . esc($propertyName) . '</code>';
        if(is_array($spec) && isset($spec['description'])){
            echo '<div class="small text-secondary">' . esc($spec['description']) . '</div>';
        }
        echo '</td><td class="propertyValue">';
        $values = is_array($spec) ? $spec['values'] : ["string"];
        if(count($values) === 1 && $values[0] === "integer"){
            echo '<input class="form-control form-control-sm" type="number" ';
            if(isset($spec["int_min"])){
                echo 'min="' . esc($spec["int_min"]) . '" ';
            }
            if(isset($spec["int_max"])){
                echo 'max="' . esc($spec["int_max"]) . '" ';
            }
            echo 'name="' . esc($propertyName) . '" value="' . esc($propertyValue) . '">';
        }
        elseif(count($values) === 1){
            echo '<input class="form-control form-control-sm" type="text" name="' . esc($propertyName) . '" value="' . esc($propertyValue) . '">';
        }
        else{
            echo '<select name="' . esc($propertyName) . '" class="form-select form-select-sm">';
            // A value the list doesn't have is kept as an option, so saving the form doesn't change it.
            if(!in_array($propertyValue, $values, true)){
                echo '<option value="' . esc($propertyValue) . '" selected>' . esc($propertyValue) . '</option>';
            }
            foreach($values as $value){
                echo '<option value="' . esc($value) . '"' . ($value === $propertyValue ? ' selected' : '') . '>' . esc($value) . '</option>';
            }
            echo '</select>';
        }
        echo '</td><td class="text-secondary small">' . (is_array($spec) ? esc((string) $spec["default"]) : "") . '</td></tr>';
    }
    echo '
                </tbody>
            </table>
            <div class="propertiesSave">
                <button class="btn btn-success" type="submit" name="submit" onclick="this.textContent=\'Saving...\'">Save</button>
            </div>
            </form>
        </div>
    ';
}
elseif($f === "manager_runtime_serverproperties_submit"){
    $expectedProperties = customAction("mcservers", "serverPropertiesFileInfo");
    $currentProperties = customAction("mcservers", "parseServerPropertiesFile", [$id]);

    // PHP changes dots (and spaces) in form field names to underscores, so rcon.password arrives as rcon_password.
    // Match the posted names back to the real property names.
    $propertyNames = [];
    foreach(array_merge(array_keys(is_array($expectedProperties) ? $expectedProperties : []), array_keys(is_array($currentProperties) ? $currentProperties : [])) as $propertyName){
        $propertyNames[str_replace(['.', ' '], '_', (string) $propertyName)] = (string) $propertyName;
    }

    $changedProperties = array();
    foreach($_POST as $postedName => $potentialPropertyValue){
        if(isset($propertyNames[$postedName]) && is_string($potentialPropertyValue)){
            $changedProperties[$propertyNames[$postedName]] = $potentialPropertyValue;
        }
    }

    // Only changes the properties from the form, anything else already in server.properties is kept.
    if(customAction("mcservers", "editServerPropertiesFile", [$id, $changedProperties])){
        html::loadurl('/mcservers/manager/?setPage=runtime_serverproperties&applied=1&id=' . $id);
    }
    else{
        echo "Failed.";
    }
}
elseif($f === "manager_page_mods"){
    echo contentPage("mod", "Mods", "Mod", customAction("mcservers", "listContents", [$id, "mod"]));
}
elseif($f === "manager_page_datapacks"){
    echo contentPage("datapack", "Datapacks", "Datapack", customAction("mcservers", "listContents", [$id, "datapack"]));
}
elseif($f === "manager_page_plugins"){
    echo contentPage("plugin", "Plugins", "Plugin", customAction("mcservers", "listContents", [$id, "plugin"]));
}
elseif($f === "manager_page_resourcepacks"){
    echo contentPage("resourcepack", "Resourcepacks", "Resourcepack", customAction("mcservers", "listContents", [$id, "resourcepack"]));
}
elseif($f === "manager_page_mods_addnew"){
    echo modrinthInitialHtml();
}
elseif($f === "manager_page_datapacks_addnew"){
    echo modrinthInitialHtml();
}
elseif($f === "manager_page_plugins_addnew"){
    echo modrinthInitialHtml();
}
elseif($f === "manager_page_resourcepacks_addnew"){
    echo modrinthInitialHtml();
}
elseif($f === "manager_page_update"){
    $serverInfo = website_mcservers::serverInfo($id);
    if(!is_array($serverInfo)){
        echo "Failed to get server information";
        exit;
    }

    $type = (string) $serverInfo['version']['type'];
    // Forge and NeoForge are made with an installer, which takes minutes, so they are always updated in the background.
    $installer = is_string($serverInfo['setup']['installerFunction'] ?? null);
    $mods = ($serverInfo['abilities']['mods'] ?? false) === true;
    $current = serverTypeName($type) . " " . $serverInfo['version']['version'] . (isset($serverInfo['version']['specialVersion']) && $serverInfo['version']['specialVersion'] !== "" && $serverInfo['version']['specialVersion'] !== null ? " (" . $serverInfo['version']['specialVersion'] . ")" : "");
    echo '
        <div class="mcsPage">
            <h4>Update</h4>
            <p class="text-secondary">This server is ' . esc($current) . '.</p>
            ' . ($mods ? '<div class="alert alert-warning">Mods aren\'t updated with the server. Before updating to another Minecraft version, check each mod has a version for it: a mod made for another version can stop the server starting.</div>' : '') . '
            <div class="mcsCard mcsForm">
    ';

    $channels = customAction("mcservers", "listChannels", [$type]);
    if(is_array($channels) && !empty($channels)){
        echo '
            <label class="form-label" for="channels">Update channel</label>
            <select id="channels" class="form-select mb-3" onchange="' . esc('updateVersions(' . jsString($type) . ',' . jsString($serverInfo['version']['version']) . ', true' . ($mods ? ', ' . jsString($serverInfo['version']['version']) : '') . ');') . '">
                ';
                foreach($channels as $channel){
                    $name = ucfirst($channel);
                    echo '<option value="' . esc($channel) . '">' . esc($name) . '</option>';
                }
                echo '
            </select>
        ';
    }

    echo '
                <label class="form-label" for="versions">Version</label>
                <select id="versions" class="form-select mb-3" onchange="' . esc('updateSpecialVersions(' . jsString($type) . ');') . '">
                </select>

                <label class="form-label" for="specialversions">Build</label>
                <select id="specialversions" class="form-select mb-3">
                </select>

                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="updateBackupFirst" checked>
                    <label class="form-check-label" for="updateBackupFirst">Back up the server first, as a backup by hand</label>
                </div>
                <div class="form-text mb-3">' . ($installer
                    ? 'Installing ' . esc(serverTypeName($type)) . ' takes a few minutes. If the server is running, players are warned, it is stopped for the update and started again afterwards.'
                    : 'With a backup, a running server is stopped for it (players are warned) and started again afterwards. Without one, the server is updated straight away and runs the new version the next time it starts.') . '
                    Worlds opened in a newer Minecraft version can\'t be opened in an older one, a backup is the way back.</div>

                <button id="updateButton" class="btn btn-success" onclick="' . esc('startUpdate(' . ($installer ? 'true' : 'false') . ');') . '">Update</button>
                <div id="updateStatus" class="mt-3" hidden></div>
                <script>updateCurrent = {version: ' . jsString((string) $serverInfo['version']['version']) . ', build: ' . jsString((string) ($serverInfo['version']['specialVersion'] ?? "")) . '}; updateVersions(' . jsString($type) . ',' . jsString($serverInfo['version']['version']) . ', true' . ($mods ? ', ' . jsString($serverInfo['version']['version']) : '') . '); pollUpdate(true);</script>
            </div>
        </div>
    ';
}
elseif($f === "manager_page_actions"){
    // Moving to another PC, when there are other PCs.
    $pcs = customAction("mcservers", "listNodes", []);
    $here = customAction("mcservers", "serverNode", [$id]);
    $here = is_string($here) ? $here : "";
    $states = customAction("mcservers", "getManagerStates", [false]);
    $state = is_array($states) ? (string) ($states[$id]['state'] ?? "unknown") : "unknown";
    $moves = customAction("mcservers", "moveStatus", [$id]);
    $backups = customAction("mcservers", "backupOverview", [$id]);
    $backupList = is_array($backups) ? $backups['backups'] : [];
    $backupBytes = array_sum(array_column($backupList, 'size'));
    $pcLabel = fn($name) => $name === "" ? "the main PC" : $name;
    $moveCard = '';
    if(is_array($pcs) && count($pcs) > 1){
        $options = '';
        foreach($pcs as $pc){
            if((string) $pc['name'] === $here){
                continue;
            }
            $options .= '<option value="' . esc((string) $pc['name']) . '"' . ($pc['reachable'] ? '' : ' disabled') . '>' . esc($pc['name'] === "" ? "The main PC (" . preg_replace('/^This PC \((.*)\)$/', '$1', (string) $pc['label']) . ")" : (string) $pc['name']) . ($pc['reachable'] ? '' : " (can't be reached)") . '</option>';
        }
        $latest = is_array($moves) && isset($moves[0]) ? $moves[0] : null;
        // A finished move is shown for a while, so how it went can be seen after the page reloads.
        if(is_array($latest) && $latest['done'] && time() - (int) $latest['finishedAt'] > 600){
            $latest = null;
        }
        $moveCard = '
            <div class="mcsCard" id="moveCard">
                <h6 class="mb-1">Move to another PC</h6>
                <div class="text-secondary small">The server is copied to the other PC, which runs it from then on, then it is deleted from ' . esc($pcLabel($here)) . '. Its ' . count($backupList) . ' backup' . (count($backupList) === 1 ? ' stays' : 's stay') . ' on ' . esc($pcLabel($here)) . ' and its new backups are made on the other PC. Its automatic backup schedule carries on where it left off, and proxies that send players to it are given its new address.</div>
                <div class="d-flex gap-2 mt-3 align-items-center flex-wrap">
                    <select id="moveTo" class="form-select form-select-sm" style="max-width:280px;">' . $options . '</select>
                    <button id="moveButton" class="btn btn-sm btn-outline-light" onclick="moveServerAsk();"' . ($state === "stopped" ? '' : ' disabled') . '>Move server</button>
                </div>
                ' . ($state === "stopped" || $state === "moving" ? '' : '<div class="form-text">Stop the server to move it.</div>') . '
                <div id="moveConfirm" class="alert alert-warning mt-3 mb-0" hidden></div>
                <div id="moveProgress" class="mt-3" hidden></div>
            </div>
            <script>moveInit(' . jsString(['here' => $here, 'hereLabel' => $pcLabel($here), 'backups' => count($backupList), 'backupBytes' => $backupBytes, 'job' => $latest]) . ');</script>
        ';
    }
    echo '
        <div class="mcsPage">
            <h4>Actions</h4>
            <div class="mcsCard d-flex align-items-center gap-3">
                <div>
                    <h6 class="mb-1">Update</h6>
                    <div class="text-secondary small">Change the server to another version or build.</div>
                </div>
                <button onclick="setContentPage(\'update\');" class="btn btn-primary ms-auto">Update server</button>
            </div>
            <div class="mcsCard mcsDanger d-flex align-items-center gap-3">
                <div>
                    <h6 class="mb-1">Delete</h6>
                    <div class="text-secondary small">Deletes the server and its worlds. Its backups are kept.</div>
                </div>
                <button onclick="window.location.href=\'/mcservers/api/?function=delete_server&id=' . $id . '\';" class="btn btn-outline-danger ms-auto">Delete server</button>
            </div>
            ' . $moveCard . '
        </div>
    ';
}
elseif($f === "move_server"){
    $result = customAction("mcservers", "moveServer", [$id, (string) ($_GET['to'] ?? "")]);
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.33.0"]);
}
elseif($f === "move_status"){
    $moves = customAction("mcservers", "moveStatus", [$id]);
    echo json_encode(is_array($moves) ? ['success' => true, 'moves' => $moves] : ['success' => false, 'error' => "Failed to contact the server manager"]);
}
elseif($f === "modrinthContentSearch"){
    $serverInfo = website_mcservers::serverInfo($id);

    $type = (string) ($_GET['type'] ?? "");
    if($type === "resourcepack"){
        $loader = "minecraft";
    }
    elseif($type === "datapack"){
        $loader = "datapack";
    }
    else{
        $loader = $serverInfo['version']['type'];
    }
    $results = runFunctionWithArgs("modrinth_api::search", [(string) ($_GET['query'] ?? ""), $loader, contentGameVersion($serverInfo), $type, !($type === "resourcepack" || $type === "datapack")]);
    if(!is_array($results) || !isset($results['results']) || !is_array($results['results'])){
        echo '<div class="text-danger">Failed to search Modrinth.</div>';
        exit;
    }
    
    $resultsTotal = count($results['results']);
    $currentResult = 1;
    if($resultsTotal === 0){
        echo '<div class="text-secondary">Nothing that works with this server was found.</div>';
    }
    else{
        foreach($results['results'] as $result){
            echo '
                <div class="modrinthResult">
                    <img class="modrinthIcon" src="' . esc($result['icon_url'] ?? '') . '" alt="">
                    <div class="modrinthText">
                        <div class="modrinthTitle text-truncate">' . esc($result['title']) . '</div>
                        <div class="modrinthDescription">' . esc($result['description']) . '</div>
                        <div class="modrinthStats">
                            <span><i class="bi bi-download"></i> ' . number_format($result['downloads']) . '</span>
                            <span><i class="bi bi-person"></i> ' . esc($result['author']) . '</span>
                            <span><i class="bi bi-clock-history"></i> ' . esc(timeAgo((string) $result['date_modified'])) . '</span>
                        </div>
                    </div>
                    <button class="btn btn-outline-light btn-sm modrinthAdd" onclick="' . esc('modrinthContentLoadResultVersions(' . jsString($result['project_id']) . ',' . jsString(html::encodeInString($result['title'])) . ');') . '">Choose version</button>
                </div>
            ';
            $currentResult++;
        }
    }
}
elseif($f === "modrinthContentLoadResultVersions"){
    $serverInfo = website_mcservers::serverInfo($id);

    $type = (string) ($_GET['type'] ?? "");
    if($type === "resourcepack"){
        $loader = "minecraft";
    }
    elseif($type === "datapack"){
        $loader = "datapack";
    }
    else{
        $loader = $serverInfo['version']['type'];
    }
    $results = runFunctionWithArgs("modrinth_api::listProjectVersions", [(string) ($_GET['projectId'] ?? ""), contentGameVersion($serverInfo), $loader]);
    
    if(is_array($results) && !empty($results)){
        $resultsTotal = count($results);
        $currentResult = 1;
        if($resultsTotal === 0){
            echo '<div class="text-secondary">No versions of this work with this server.</div>';
        }
        else{
            echo '<div class="mb-2"><button class="btn btn-sm btn-outline-secondary" onclick="modrinthBackToSearch();"><i class="bi bi-arrow-left"></i> Back to the search</button></div>';
            foreach($results as $result){
                echo '
                    <div class="modrinthResult">
                        <div class="modrinthText">
                            <div class="modrinthTitle text-truncate">' . esc($result['name']) . '</div>
                            <div class="modrinthDescription">' . esc($result['version_number']) . '</div>
                            <div class="modrinthStats">
                                <span><i class="bi bi-download"></i> ' . number_format($result['downloads']) . '</span>
                                <span><i class="bi bi-tag"></i> ' . esc($result['version_type']) . '</span>
                                <span><i class="bi bi-clock-history"></i> ' . esc(timeAgo((string) $result['date_published'])) . '</span>
                            </div>
                        </div>
                        <button class="btn btn-success btn-sm modrinthAdd" onclick="' . esc('this.disabled = true; this.textContent = "Adding..."; modrinthContentApply(' . jsString($_GET['projectId']) . ',' . jsString($result['id']) . ');') . '">Add this version</button>
                    </div>
                ';
                $currentResult++;
            }
        }
    }
    else{
        echo '<div class="mb-2"><button class="btn btn-sm btn-outline-secondary" onclick="modrinthBackToSearch();"><i class="bi bi-arrow-left"></i> Back to the search</button></div>';
        echo '<div class="text-secondary">No versions of this work with this server.</div>';
    }
}
elseif($f === "content_updates"){
    // Which mods, plugins or datapacks have newer versions on Modrinth, see mcservers' contentUpdates().
    $type = (string) ($_GET['type'] ?? "");
    $result = customAction("mcservers", "contentUpdates", [$id, $type]);
    $states = customAction("mcservers", "getManagerStates", [false]);
    if(!is_array($result)){
        $result = ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than 1.40.0", 'files' => []];
    }
    $result['state'] = is_array($states) ? (string) ($states[$id]['state'] ?? "unknown") : "unknown";
    echo json_encode($result);
}
elseif($f === "content_update" || $f === "content_link" || $f === "content_unlink" || $f === "content_delete"){
    $data = json_decode((string) file_get_contents('php://input'), true);
    $type = is_array($data) ? (string) ($data['type'] ?? "") : "";
    if($f === "content_update"){
        $files = is_array($data) && is_array($data['files'] ?? null) ? array_values(array_filter($data['files'], 'is_string')) : [];
        // newer: to the newer, less stable, versions (mcservers 1.40.2), only sent when asked so older versions still update.
        $result = customAction("mcservers", "updateContent", ($data['newer'] ?? false) === true ? [$id, $type, $files, true] : [$id, $type, $files]);
    }
    elseif($f === "content_link"){
        $result = customAction("mcservers", "linkContent", [$id, $type, (string) ($data['file'] ?? ""), (string) ($data['projectId'] ?? "")]);
    }
    elseif($f === "content_delete"){
        $result = customAction("mcservers", "deleteContent", [$id, $type, (string) ($data['file'] ?? "")]);
    }
    else{
        $result = customAction("mcservers", "unlinkContent", [$id, $type, (string) ($data['file'] ?? "")]);
    }
    echo json_encode(is_array($result) ? $result : ['success' => false, 'error' => "Failed to contact the server manager, or mcservers is older than " . ($f === "content_delete" ? "1.40.2" : "1.40.0")]);
}
elseif($f === "content_link_search"){
    // Modrinth projects to link a file added by hand to.
    $serverInfo = website_mcservers::serverInfo($id);
    $type = (string) ($_GET['type'] ?? "");
    if(!is_array($serverInfo) || !in_array($type, ["mod", "plugin", "datapack"], true)){
        echo json_encode(['success' => false, 'error' => "Unknown server or type"]);
        exit;
    }
    $loader = $type === "datapack" ? "datapack" : $serverInfo['version']['type'];
    $results = runFunctionWithArgs("modrinth_api::search", [(string) ($_GET['query'] ?? ""), $loader, contentGameVersion($serverInfo), $type, $type !== "datapack", 10]);
    echo json_encode(is_array($results) && is_array($results['results'] ?? null) ? ['success' => true, 'results' => $results['results']] : ['success' => false, 'error' => "Modrinth couldn't be searched"]);
}
elseif($f === "modrinthContentApply"){
    $result = customAction("mcservers", "addModrinthContentToServer", [$id, $_GET['projectId'], $_GET['projectVersion'], $_GET['type']]);
    $label = ['mod' => "mods", 'plugin' => "plugins", 'datapack' => "datapacks", 'resourcepack' => "resourcepacks"][(string) ($_GET['type'] ?? "")] ?? null;
    if(is_string($result)){
        echo '<div class="alert alert-success">Added. ' . ($label !== null ? '<a href="#" class="alert-link" onclick="setContentPage(\'' . $label . '\'); return false;">See the ' . $label . '</a>.' : '') . '</div>';
        echo '<pre class="mcsCode small">' . esc($result) . '</pre>';
    }
    else{
        echo '<div class="alert alert-danger">It couldn\'t be added.</div>';
    }
}
else{
    echo "Function not found.";
}

function listContent($contents):string{
    $return = "";
    if(is_array($contents)){
        foreach($contents as $fileName => $fileData){
            $return .= '<a>' . esc($fileName) . '</a><br>';
        }
    }
    return $return;
}
function modrinthInitialHtml():string{
    $type = (string) ($_GET['type'] ?? "");
    return '
        <div class="mcsPage">
            <div class="d-flex align-items-center gap-2 mb-1">
                <h4 class="mb-0">Add from Modrinth</h4>
            </div>
            <p class="text-secondary">Only versions that work with this server are shown.</p>
            <div class="input-group mb-2" id="modrinthSearchGroup">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input id="modrinthContentSearchBar" onkeyup="modrinthContentSearchDebounced();" class="form-control" type="text" placeholder="Search Modrinth" autocomplete="off">
                <button id="modrinthContentSearchButton" onclick="modrinthContentSearch();" class="btn btn-outline-light"><span id="modrinthContentSearchButtonImage">Search</span></button>
            </div>
            <div id="modrinthContentSearchResults"></div>
        </div>
        <script>modrinthContentSearch();</script>
    ';
}
function timeAgo(string $date):string{
    try{
        $interval = (new DateTime())->diff(new DateTime($date));
    }
    catch(Exception $e){
        return "";
    }
    if($interval->y > 0){
        return $interval->y . ' year' . ($interval->y > 1 ? 's' : '') . ' ago';
    }
    if($interval->m > 0){
        return $interval->m . ' month' . ($interval->m > 1 ? 's' : '') . ' ago';
    }
    if($interval->d >= 7){
        $weeks = (int) floor($interval->d / 7);
        return $weeks . ' week' . ($weeks > 1 ? 's' : '') . ' ago';
    }
    if($interval->d > 0){
        return $interval->d . ' day' . ($interval->d > 1 ? 's' : '') . ' ago';
    }
    return "today";
}
/**
 * The Minecraft version to look for a server's content on Modrinth with, or false for any: proxies (Velocity, Waterfall) have their
 * own version, and their plugins list the Minecraft versions they let players join with. The same as mcservers::contentGameVersion().
 */
function contentGameVersion(array $serverInfo):string|false{
    return in_array($serverInfo['version']['type'] ?? "", ["velocity", "waterfall", "bungeecord"], true) ? false : (string) ($serverInfo['version']['version'] ?? "");
}
function contentPage(string $type, string $plural, string $singular, $contents):string{
    // Mods, plugins and datapacks can be checked for updates on Modrinth (mcservers 1.40.0), resource packs are a link in server.properties.
    $updatable = in_array($type, ["mod", "plugin", "datapack"], true);
    $html = '
        <div class="mcsPage">
            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                <h4 class="mb-0">' . $plural . '</h4>
                <div class="ms-auto d-flex gap-2">
                    ' . ($updatable ? '<button id="contentUpdateAll" class="btn btn-success btn-sm" hidden onclick="contentUpdateAll();"></button>
                    <button id="contentCheckButton" class="btn btn-outline-light btn-sm" onclick="contentCheck();"><i class="bi bi-arrow-repeat"></i> Check for updates</button>' : '') . '
                    <button class="btn btn-primary btn-sm" onclick="setModrinthContentType(\'' . $type . '\'); setContentPage(\'' . strtolower($plural) . '_addnew\');"><i class="bi bi-plus-lg"></i> Add ' . strtolower($singular) . '</button>
                </div>
            </div>
    ';
    if(!is_array($contents)){
        return $html . '<div class="alert alert-danger">The ' . strtolower($plural) . ' couldn\'t be listed.</div></div>';
    }
    $html .= '<p class="text-secondary">' . count($contents) . ' ' . strtolower(count($contents) === 1 ? $singular : $plural) . '.' . ($updatable ? '' : ' To remove one, delete its file in Files.')
        . ($updatable ? ' Check for updates also finds which of those added by hand are on Modrinth, others can be linked to their Modrinth project to be updated.' : '') . '</p>';
    if($updatable){
        $html .= '<div id="contentStatus" class="mb-2" hidden></div><div id="contentLinkPanel" class="mcsCard mb-3" hidden></div>';
    }
    if($contents === []){
        return $html . '</div>';
    }
    $html .= '<table class="table table-dark table-sm align-middle" id="contentTable"><thead><tr><th>File</th><th>From</th>' . ($updatable ? '<th>Version</th><th></th><th></th>' : '') . '</tr></thead><tbody>';
    foreach($contents as $fileName => $fileData){
        $projectId = is_array($fileData) && is_string($fileData['projectId'] ?? null) ? $fileData['projectId'] : null;
        $html .= '<tr data-file="' . esc((string) $fileName) . '"><td class="text-break">' . esc((string) $fileName) . '</td><td class="contentFrom">'
            . ($projectId !== null ? '<a class="link-light" target="_blank" rel="noopener" href="https://modrinth.com/project/' . esc(rawurlencode($projectId)) . '">Modrinth <i class="bi bi-box-arrow-up-right small"></i></a>' : '<span class="text-secondary">Added by hand</span>')
            . '</td>' . ($updatable ? '<td class="contentVersion text-secondary small"></td><td class="contentAction text-end"></td><td class="contentDelete text-end" style="width: 1%;"><button class="btn btn-sm btn-outline-danger" title="Delete" onclick="contentDelete(this);"><i class="bi bi-trash"></i></button></td>' : '') . '</tr>';
    }
    return $html . '</tbody></table></div>' . ($updatable ? '<script>contentInit(' . jsString($type) . ');</script>' : '');
}
