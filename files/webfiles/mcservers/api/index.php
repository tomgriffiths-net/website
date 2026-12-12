<?php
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
    }

    $versions = customAction("mcservers", "listVersions", $args);
    foreach(is_array($versions) ? $versions : [] as $version){
        echo '<option value="' . esc($version) . '">' . esc($version) . '</option>';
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
    
    foreach(is_array($versions) ? $versions : [] as $version){
        echo '<option value="' . esc($version) . '">' . esc($version) . '</option>';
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

    if(isset($_GET["confirm"])){
        customAction("mcservers", "deleteServer", [$id]);
        header("Location: /mcservers/list/");
    }
    else{
        html::head();
        html::top("mcservers","Delete server");
        echo '
            <h2>Are you sure you want to delete server ' . $id . '?</h2>
            <br>
            <a href="/mcservers/api/?function=delete_server&id=' . $id . '&confirm=1">
                <button onclick="document.getElementById(\'loaddiv\').innerHTML = \'<h3>Deleting Server...</h3>\';" class="btn btn-danger" style="background-color:red;border-color:red">
                    YES!
                </button>
            </a>
            <br>
            <div id="loaddiv"></div>
            <br>
            <br>
            <a href="/mcservers/list/"><button class="btn btn-success">NO!</button></a>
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

    $server = customAction("mcservers", "createServer", [$version, $serverData]);
    if($server){
        echo '
            <p>Created!</p>
            <script>window.location.href= "/mcservers/manager/?setPage=home&id=' . $server . '";</script>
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
                    <div class="usageBar">
                        <div class="usageBarPercent" id="servercpuusage"></div>
                        <div class="usageBarText">
                            <a id="servercputext">CPU</a>
                        </div>
                    </div>
                    <div class="usageBar">
                        <div class="usageBarPercent" id="servermemoryusage"></div>
                        <div class="usageBarText">
                            <a id="servermemorytext">Memory</a>
                        </div>
                    </div>
                </div>
                <div id="homepage_mainStateButtonDiv">
                    <button onclick="changeState(); this.blur()" style="background-color:orange; font-size:1.3em;" id="statebutton">Loading...</button>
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
elseif($f === "manager_page_runtime"){
    $serverInfo = website_mcservers::serverInfo($id);
    if($serverInfo['spec']['hasPropertiesFile'] === true){
        echo '<button class="btn btn-primary" onclick="setContentPage(\'runtime_serverproperties\');">server.properties</button>';
    }

    $runCommand = customAction("mcservers", "whatIsTheStartCommand", [$id]);
    if(is_string($runCommand)){
        echo '<div style="margin-top:20px;">Run command: ' . esc($runCommand) . '</div>';
    }
}
elseif($f === "manager_page_runtime_serverproperties"){
    $propertiesSpec = customAction("mcservers", "serverPropertiesFileInfo");
    $serverProperties = customAction("mcservers", "parseServerPropertiesFile", [$id]);
    if(!is_array($serverProperties)){
        echo "Failed to read server.properties";
        exit;
    }
    if(!is_array($propertiesSpec)){
        $propertiesSpec = [];
    }
    echo '<form action="/mcservers/api/?function=manager_runtime_serverproperties_submit&id=' . $id . '" method="post">';
    foreach($serverProperties as $propertyName => $propertyValue){
        $propertyName = (string) $propertyName;
        $propertyValue = (string) $propertyValue;
        echo '
            <style>.form-control, .form-select{max-width:300px; margin-left:1rem; margin-right:1rem;}</style>
            <div style="width:100%; height:50px; overflow:hidden; margin-bottom:5px; border-color:grey; border-radius:5px; border-width:1px; border-style:solid; padding:5px; display:flex; align-items:center;">
                <div style="width:270px;">
                    <a style="float:right">' . esc($propertyName) . ':</a>
                </div>
                ';
                if(isset($propertiesSpec[$propertyName])){
                    $values = $propertiesSpec[$propertyName]["values"];
                    if(count($values) === 1){
                        if($values[0] === "integer"){
                            echo '<input class="form-control" type="number" ';
                            if(isset($propertiesSpec[$propertyName]["int_min"])){
                                echo 'min="' . esc($propertiesSpec[$propertyName]["int_min"]) . '" ';
                            }
                            if(isset($propertiesSpec[$propertyName]["int_max"])){
                                echo 'max="' . esc($propertiesSpec[$propertyName]["int_max"]) . '" ';
                            }
                            echo 'name="' . esc($propertyName) . '" value="' . esc($propertyValue) . '">';
                        }
                        else{
                            echo '<input class="form-control" type="text" name="' . esc($propertyName) . '" value="' . esc($propertyValue) . '">';
                        }
                    }
                    else{
                        echo '<select name="' . esc($propertyName) . '" class="form-select">';
                            // A value the list doesn't have is kept as an option, so saving the form doesn't change it.
                            if(!in_array($propertyValue, $values, true)){
                                echo '<option value="' . esc($propertyValue) . '" selected>' . esc($propertyValue) . '</option>';
                            }
                            foreach($values as $value){
                                echo '<option value="' . esc($value) . '" '; if($value === $propertyValue){echo 'selected ';} echo '>' . esc($value) . '</option>';
                            }
                        echo '</select>';
                    }
                    echo '
                        <div style="width:210px;">
                            <a>Default: ' . esc($propertiesSpec[$propertyName]["default"]) . '</a>
                        </div>
                        <img style="height:30px; margin-left:5px; cursor:pointer; width:auto; filter:invert(100%);" src="' . $filesUrl . '/img/info-icon.svg" title="' . esc($propertiesSpec[$propertyName]["description"]) . '">
                    ';
                }
                else{
                    echo '<input class="form-control" type="text" name="' . esc($propertyName) . '" value="' . esc($propertyValue) . '">';
                }
                echo '
            </div>
        ';
    }
    echo '
        <button class="btn btn-success" type="submit" name="submit" onclick="this.innerHTML=\'Loading...\'">Apply</button>
        </form>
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
    if(runFunctionWithArgs("mcservers::editServerPropertiesFile", [$id, $changedProperties])){
        html::loadurl('/mcservers/manager/?setPage=runtime_serverproperties&settingsApplied=true&id=' . $id);
    }
    else{
        echo "Failed.";
    }
}
elseif($f === "manager_page_mods"){
    echo '
        <button class="btn btn-primary" onclick="setModrinthContentType(\'mod\'); setContentPage(\'mods_addnew\');">Add Mod</button>
        <br>
    ';
    echo listContent(customAction("mcservers", "listContents", [$id, "mod"]));
}
elseif($f === "manager_page_datapacks"){
    echo '
        <button class="btn btn-primary" onclick="setModrinthContentType(\'datapack\'); setContentPage(\'datapacks_addnew\');">Add Datapack</button>
        <br>
    ';
    echo listContent(customAction("mcservers", "listContents", [$id, "datapack"]));
}
elseif($f === "manager_page_plugins"){
    echo '
        <button class="btn btn-primary" onclick="setModrinthContentType(\'plugin\'); setContentPage(\'plugins_addnew\');">Add Plugin</button>
        <br>
    ';
    echo listContent(customAction("mcservers", "listContents", [$id, "plugin"]));
}
elseif($f === "manager_page_resourcepacks"){
    echo '
        <button class="btn btn-primary" onclick="setModrinthContentType(\'resourcepack\'); setContentPage(\'resourcepacks_addnew\');">Add Resourcepack</button>
        <br>
    ';
    echo listContent(customAction("mcservers", "listContents", [$id, "resourcepack"]));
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

    if(is_string($serverInfo['setup']['installerFunction'] ?? null)){
        echo "Unable to update servers that have an installer.";
        exit;
    }

    echo '<style>.form-select{max-width:400px;}</style>';

    $channels = customAction("mcservers", "listChannels", [$serverInfo['version']['type']]);
    if(is_array($channels) && !empty($channels)){
        echo '
            <h5>Select update channel:<br></h5>
            <select id="channels" class="form-select" onchange="' . esc('updateVersions(' . jsString($serverInfo['version']['type']) . ',' . jsString($serverInfo['version']['version']) . ');') . '">
                ';
                foreach($channels as $channel){
                    $name = ucfirst($channel);
                    echo '<option value="' . esc($channel) . '">' . esc($name) . '</option>';
                }
                echo '
            </select>
            <script>updateVersions(' . jsString($serverInfo['version']['type']) . ',' . jsString($serverInfo['version']['version']) . ');</script>
            <br>
        ';
    }

    echo '
        <h5>Select major version:<br></h5>
        <select id="versions" class="form-select" onchange="' . esc('updateSpecialVersions(' . jsString($serverInfo['version']['type']) . ');') . '">
        </select>
        <br>

        <h5>Select minor version:<br></h5>
        <select id="specialversions" class="form-select">
        </select>
        <br>

        <button class="btn btn-success" onclick="ajax(\'/mcservers/api/?function=updateServer&id=' . $id . '&version=\' + encodeURIComponent(document.getElementById(\'versions\').value) + \'&specialversion=\' + encodeURIComponent(document.getElementById(\'specialversions\').value),\'content\');">Update</button>
    ';
}
elseif($f === "manager_page_actions"){
    echo '
        <button onclick="window.location.href=\'/mcservers/api/?function=delete_server&id=' . $id . '\';" class="btn btn-danger">Delete Server</button>
        <button onclick="setContentPage(\'update\');" class="btn btn-primary">Update Server</button>
    ';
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
    $results = runFunctionWithArgs("modrinth_api::search", [(string) ($_GET['query'] ?? ""), $loader, $serverInfo['version']['version'], $type, !($type === "resourcepack" || $type === "datapack")]);
    if(!is_array($results) || !isset($results['results']) || !is_array($results['results'])){
        echo 'Failed to search Modrinth';
        exit;
    }
    
    $resultsTotal = count($results['results']);
    $currentResult = 1;
    if($resultsTotal === 0){
        echo 'No Compatible Results';
    }
    else{
        foreach($results['results'] as $result){
            echo '
                <div style="width:100%; height:100px; display:flex; border-color:lightgrey; border-radius:5px; border-width:1px; border-style:solid; padding:5px;">
                    <img style="height:100%; border-radius:5px; aspect-ratio:1" src="' . esc($result['icon_url'] ?? '') . '">
                    <div>
                        <div style="margin-left:6px; width:400px; height:60px; overflow:hidden;">
                            <p style="position:relative; top:-5px; font-size:1.1rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">' . esc($result['title']) . '</p>
                            <p style="position:relative; top:-18px; left:1px; color:grey; font-size:0.7rem; display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:2; overflow:hidden; text-overflow:ellipsis;">' . esc($result['description']) . '</p>
                        </div>
                        <div style="display:flex; margin-left:6px; width:450px; margin-top:10px; height:calc(100% - 70px);">
                            <div style="height:100%; display:flex;">
                                <img style="height:100%; aspect-ratio:1;" src="' . $filesUrl . '/img/download.png">
                                <p style="position:relative; top:-3px; left:3px;">' . number_format($result['downloads']) . '</p>
                            </div>
                            <div style="margin-left:30px; height:100%; display:flex;">
                                <img style="height:100%; aspect-ratio:1;" src="' . $filesUrl . '/img/user.png">
                                <p style="position:relative; top:-3px; left:4px;">' . esc($result['author']) . '</p>
                            </div>
                            <div style="margin-left:30px; height:100%; display:flex;">
                                <img style="height:100%; aspect-ratio:1;" src="' . $filesUrl . '/img/back-clock.png">
                                <p style="position:relative; top:-3px; left:4px;">';
                                    $givenDatetime = new DateTime($result['date_modified']);
                                    // Get the current datetime as a DateTime object
                                    $currentDatetime = new DateTime();
                                    // Calculate the difference between the two DateTime objects
                                    $interval = $currentDatetime->diff($givenDatetime);
                                    // Check and format the difference
                                    if ($interval->y > 0) {
                                        // If difference is in years
                                        echo $interval->y . ' year' . ($interval->y > 1 ? 's' : '');
                                    } elseif ($interval->m > 0) {
                                        // If difference is in months
                                        echo $interval->m . ' month' . ($interval->m > 1 ? 's' : '');
                                    } elseif ($interval->d >= 7) {
                                        // If difference is in weeks
                                        $weeks = floor($interval->d / 7);
                                        echo $weeks . ' week' . ($weeks > 1 ? 's' : '');
                                    } else {
                                        // If difference is in days
                                        echo $interval->d . ' day' . ($interval->d > 1 ? 's' : '');
                                    }
                                echo '</p>
                            </div>
                        </div>
                    </div>
                    <div onclick="' . esc('modrinthContentLoadResultVersions(' . jsString($result['project_id']) . ',' . jsString(html::encodeInString($result['title'])) . ');') . '" style="height:100%; flex:1; cursor:pointer; border-color:lightgrey; border-radius:5px; border-width:1px; border-style:solid; padding:5px; text-align:center;">
                        <img style="height:calc(100% - 40px);" src="' . $filesUrl . '/img/plus.png">
                        <p style="font-size:18px; margin-top:5px;">Add Content</p>
                    </div>
                </div>
            ';
            if($currentResult < $resultsTotal){
                echo '<div style="height:5px;"></div>';
            }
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
    $results = runFunctionWithArgs("modrinth_api::listProjectVersions", [(string) ($_GET['projectId'] ?? ""), $serverInfo['version']['version'], $loader]);
    
    if(is_array($results) && !empty($results)){
        $resultsTotal = count($results);
        $currentResult = 1;
        if($resultsTotal === 0){
            echo 'No Compatible Results';
        }
        else{
            foreach($results as $result){
                echo '
                    <div style="width:100%; height:100px; display:flex; border-color:lightgrey; border-radius:5px; border-width:1px; border-style:solid; padding:5px;">
                        <div>
                            <div style="margin-left:6px; width:400px; height:60px; overflow:hidden;">
                                <p style="position:relative; top:-5px; font-size:1.1rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">' . esc($result['name']) . '</p>
                                <p style="position:relative; top:-18px; left:1px; color:grey; font-size:0.7rem">' . esc($result['version_number']) . '</p>
                            </div>
                            <div style="display:flex; margin-left:6px; width:500px; margin-top:10px; height:calc(100% - 70px);">
                                <div style="height:100%; display:flex;">
                                    <img style="height:100%; aspect-ratio:1;" src="' . $filesUrl . '/img/download.png">
                                    <p style="position:relative; top:-3px; left:3px;">' . number_format($result['downloads']) . '</p>
                                </div>
                                <div style="margin-left:40px; height:100%; display:flex;">
                                    <img style="height:100%; aspect-ratio:1;" src="' . $filesUrl . '/img/file-version.png">
                                    <p style="position:relative; top:-3px; left:3px;">' . esc($result['version_type']) . '</p>
                                </div>
                                <div style="margin-left:40px; height:100%; display:flex;">
                                    <img style="height:100%; aspect-ratio:1;" src="' . $filesUrl . '/img/back-clock.png">
                                    <p style="position:relative; top:-3px; left:4px;">';
                                        $givenDatetime = new DateTime($result['date_published']);
                                        // Get the current datetime as a DateTime object
                                        $currentDatetime = new DateTime();
                                        // Calculate the difference between the two DateTime objects
                                        $interval = $currentDatetime->diff($givenDatetime);
                                        // Check and format the difference
                                        if ($interval->y > 0) {
                                            // If difference is in years
                                            echo $interval->y . ' year' . ($interval->y > 1 ? 's' : '');
                                        } elseif ($interval->m > 0) {
                                            // If difference is in months
                                            echo $interval->m . ' month' . ($interval->m > 1 ? 's' : '');
                                        } elseif ($interval->d >= 7) {
                                            // If difference is in weeks
                                            $weeks = floor($interval->d / 7);
                                            echo $weeks . ' week' . ($weeks > 1 ? 's' : '');
                                        } else {
                                            // If difference is in days
                                            echo $interval->d . ' day' . ($interval->d > 1 ? 's' : '');
                                        }
                                    echo '</p>
                                </div>
                            </div>
                        </div>
                        <div onclick="' . esc('modrinthContentApply(' . jsString($_GET['projectId']) . ',' . jsString($result['id']) . ');') . '" style="height:100%; flex:1; cursor:pointer; border-color:lightgrey; border-radius:5px; border-width:1px; border-style:solid; padding:5px; text-align:center;">
                            <img style="height:calc(100% - 40px);" src="' . $filesUrl . '/img/plus.png">
                            <p style="font-size:18px; margin-top:5px;">Add Version</p>
                        </div>
                    </div>
                ';
                if($currentResult < $resultsTotal){
                    echo '<div style="height:5px;"></div>';
                }
                $currentResult++;
            }
        }
    }
    else{
        echo 'No Compatible Results';
    }
}
elseif($f === "modrinthContentApply"){
    $result = customAction("mcservers", "addModrinthContentToServer", [$id, $_GET['projectId'], $_GET['projectVersion'], $_GET['type']]);
    if(is_string($result)){
        echo '<pre style="color:black">' . esc($result) . '</pre>';
    }
    else{
        echo "Failed.";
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
    return '
        <div style="width:700px; height:600px; background-color:white; border-radius:5px; padding:5px;">
            <div style="display:flex; height:40px;">
                <input id="modrinthContentSearchBar" data-bs-theme="light" onkeyup="modrinthContentSearchDebounced();" style="width:625px; height:100%" class="form-control mr-sm-2" type="text" placeholder="Search Modrinth">
                <div id="modrinthContentSearchButton" onclick="modrinthContentSearch();" style="position:relative; width:60px; height:100%; margin-left:5px; border-color:lightgrey; border-radius:5px; border-width:1px; border-style:solid; cursor:pointer;">
                    <img id="modrinthContentSearchButtonImage" style="position:relative; top:50%; left:50%; transform:translate(-50%, -50%); height:30px; filter:invert(100%);" src="' . $GLOBALS['filesUrl'] . '/img/search.png">
                </div>
            </div>
            <div id="modrinthContentSearchResults" style="overflow-y:scroll; overflow-x:hidden; color:black; position:relative; top:5px; width:100%; height:calc(100% - 45px); border-color:lightgrey; border-radius:5px; border-width:1px; border-style:solid; padding:5px;">

            </div>
        </div>
    ';
}