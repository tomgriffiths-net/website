<?php
require '../../../../localfiles/global.php';

html::fullhead("mcservers", "Create Server");

$creating = isset($_GET['creating']) && website_mcservers::validateId((string) $_GET['creating']) ? (string) $_GET['creating'] : null;
$step = $creating !== null ? 4 : (!isset($_GET['type']) ? 1 : (!isset($_GET['version']) ? 2 : (!isset($_GET['name']) ? 3 : 4)));
// The PC the server is made on, "" for the main one. Carried through every step.
$node = preg_match('/^[a-z0-9_-]{0,32}$/', (string) ($_GET['node'] ?? "")) === 1 ? (string) ($_GET['node'] ?? "") : "";
$nodeQuery = $node !== "" ? "&node=" . rawurlencode($node) : "";
echo '
    <style>
        #createPage{max-width:640px; margin:24px auto; padding:0 12px;}
        .createCard{background-color:#2b2d30; border:1px solid #3a3d41; border-radius:8px; padding:18px;}
        .createSteps{display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; font-size:0.9rem;}
        .createSteps span{padding:3px 10px; border-radius:20px; background-color:#2b2d30; border:1px solid #3a3d41; color:#adb5bd;}
        .createSteps span.current{border-color:#0d6efd; color:#fff;}
        .createSteps span.done{color:#75b798;}
        .createCard .form-label{margin-bottom:4px; margin-top:12px; display:block;}
        .createCard .form-label:first-child{margin-top:0;}
    </style>
    <div id="createPage">
        <h3 class="mb-3">Create a server</h3>
        <div class="createSteps">
';
foreach(["Type", "Version", "Details", "Create"] as $index => $stepName){
    $class = $index + 1 === $step ? "current" : ($index + 1 < $step ? "done" : "");
    echo '<span class="' . $class . '">' . ($index + 1) . '. ' . $stepName . '</span>';
}
echo '
        </div>
        <div class="createCard">
';

if($creating !== null){
    // A server being made in the background (Forge and NeoForge, whose installer takes minutes): how it is going, then the server.
    echo '
        <div id="creatingStatus"><div class="spinner-border spinner-border-sm text-secondary"></div></div>
        <div id="creatingNote" class="form-text mt-3" hidden>You can leave this page, the server is listed as Installing until it is ready.</div>
        <div id="creatingBack" class="mt-3" hidden><a class="btn btn-outline-secondary" href="/mcservers/manager/create/">Start again</a></div>
        <script>
            const creatingId = ' . jsString($creating) . ';
            function showCreating(){
                fetch("/mcservers/api/?function=creation_status&id=" + creatingId)
                    .then(response => response.json())
                    .then(status => {
                        const holder = document.getElementById("creatingStatus");
                        const what = [status.type === "neoforge" ? "NeoForge" : status.type.charAt(0).toUpperCase() + status.type.slice(1), status.version, status.specialVersion ? "(" + status.specialVersion + ")" : ""].join(" ").trim();
                        if(status.status === "done"){
                            holder.textContent = "Made, opening the server...";
                            window.location.href = "/mcservers/manager/?setPage=home&id=" + creatingId;
                            return;
                        }
                        if(status.status === "creating"){
                            const seconds = status.startedAt ? Math.max(0, Math.round(Date.now() / 1000 - status.startedAt)) : 0;
                            holder.replaceChildren(document.createElement("div"), document.createElement("div"));
                            const spinner = document.createElement("span");
                            spinner.className = "spinner-border spinner-border-sm text-secondary me-2";
                            holder.children[0].append(spinner, "Installing " + what + (status.name ? " for " + status.name : "") + ", this can take a few minutes");
                            holder.children[1].className = "small text-secondary mt-1";
                            holder.children[1].textContent = "Server " + creatingId + ", " + Math.floor(seconds / 60) + "m " + (seconds % 60) + "s so far";
                            document.getElementById("creatingNote").hidden = false;
                            setTimeout(showCreating, 2000);
                            return;
                        }
                        document.getElementById("creatingNote").hidden = true;
                        document.getElementById("creatingBack").hidden = false;
                        holder.replaceChildren(document.createElement("div"));
                        holder.children[0].className = "text-danger";
                        holder.children[0].textContent = status.status === "failed"
                            ? "The server couldn\'t be made" + (what ? " (" + what + ")" : "") + ": " + (status.error || "unknown error")
                            : (status.error || "There is no server " + creatingId + " being made");
                    })
                    .catch(() => setTimeout(showCreating, 3000));
            }
            showCreating();
        </script>
    ';
}
elseif(!isset($_GET['type'])){
    $types = runFunctionWithArgs('mcservers::listKnownServerTypes');
    $nodes = customAction("mcservers", "listNodes", []);

    if(is_array($types)){
        if(is_array($nodes) && count($nodes) > 1){
            echo '<label class="form-label" for="nodeSelect">PC</label><select id="nodeSelect" class="form-select mb-3">';
            foreach($nodes as $pc){
                echo '<option value="' . esc($pc['name']) . '"' . ($pc['reachable'] ? '' : ' disabled') . ($pc['name'] === $node ? ' selected' : '') . '>'
                    . esc($pc['label'] . ($pc['reachable'] ? " (" . $pc['servers'] . " servers)" : " (can't be reached)")) . '</option>';
            }
            echo '</select>';
        }
        echo '
            <label class="form-label" for="select">Server type</label>
            <select id="select" class="form-select">
                ';
                foreach($types as $type){
                    $name = serverTypeName($type);
                    echo '<option value="' . esc($type) . '">' . esc($name) . '</option>';
                }
                echo '
            </select>
            <div class="form-text">Vanilla is plain Minecraft. Paper and Purpur run plugins, Fabric, Forge and NeoForge run mods, and Velocity is a proxy that sends players to your other servers.</div>

            <button class="btn btn-success mt-3" onclick="window.location.href=\'?type=\' + encodeURIComponent(document.getElementById(\'select\').value) + (document.getElementById(\'nodeSelect\') && document.getElementById(\'nodeSelect\').value !== \'\' ? \'&node=\' + encodeURIComponent(document.getElementById(\'nodeSelect\').value) : \'\');">Next</button>
        ';
    }
    else{
        echo "Failed to get types list";
    }
}
elseif(!isset($_GET['version'])){
    $type = (string) $_GET['type'];
    $channels = runFunctionWithArgs('mcservers::listChannels', [$type]);
    if(is_array($channels) && !empty($channels)){
        echo '
            <label class="form-label" for="channels">Update channel</label>
            <select id="channels" class="form-select" onchange="' . esc('updateVersions(' . jsString($type) . ');') . '">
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
        <select id="versions" class="form-select" onchange="' . esc('updateSpecialVersions(' . jsString($type) . ');') . '">
        </select>

        <label class="form-label" for="specialversions">Build</label>
        <select id="specialversions" class="form-select">
        </select>

        <div class="mt-3">
            <a class="btn btn-outline-secondary" href="?' . esc(ltrim($nodeQuery, "&")) . '">Back</a>
            <button class="btn btn-success" onclick="submit();">Next</button>
        </div>

        <script>
            updateVersions(' . jsString($type) . ');

            function submit(){
                window.location.href = "?type=" + encodeURIComponent(' . jsString($type) . ') + "&version=" + encodeURIComponent(document.getElementById("versions").value) + "&specialversion=" + encodeURIComponent(document.getElementById("specialversions").value) + ' . jsString($nodeQuery) . ';
            }
            function updateVersions(type){
                let url = "/mcservers/api/?function=listVersions&noid=true&type=" + encodeURIComponent(type);

                const channels = document.getElementById("channels");
                if(channels){
                    url += "&channel=" + encodeURIComponent(channels.value);
                }

                ajax(url, "versions");
            }
            function updateSpecialVersions(type){
                let url = "/mcservers/api/?function=listSpecialVersions&noid=true&type=" + encodeURIComponent(type) + "&version=" + encodeURIComponent(document.getElementById("versions").value);

                const channels = document.getElementById("channels");
                if(channels){
                    url += "&channel=" + encodeURIComponent(channels.value);
                }

                ajax(url, "specialversions");
            }
        </script>
    ';
}
elseif(!isset($_GET['name'])){
    $defaultInfo = runFunctionWithArgs('mcservers::serverTypeInfo', [(string) $_GET['type'], (string) $_GET['version'], (string) ($_GET['specialversion'] ?? "")]);
    if(is_array($defaultInfo)){
        echo '
            <form>
            <input style="display:none;" type="text" name="type" value="' . esc($_GET['type']) . '">
            <input style="display:none;" type="text" name="version" value="' . esc($_GET['version']) . '">
            <input style="display:none;" type="text" name="specialversion" value="' . esc($_GET['specialversion'] ?? "") . '">
            <input style="display:none;" type="text" name="node" value="' . esc($node) . '">

            <label class="form-label">Name</label>
            <input class="form-control" type="text" value="' . esc(serverTypeName((string) $_GET['type']) . " Server " . date("Y-m-d")) . '" name="name">

            <label class="form-label">Memory</label>
            <div class="input-group" style="max-width:220px;"><input class="form-control" min="128" type="number" value="' . esc($defaultInfo['run']['maxMem']) . '" name="maxMem"><span class="input-group-text">MB</span></div>
            <div class="form-text">The most memory the server can use. The port, world name and other main settings can be changed on its Settings page once it is made.</div>

            <details class="mt-3">
            <summary class="text-secondary">More options</summary>

            <label class="form-label">Minimum memory</label>
            <div class="input-group" style="max-width:220px;"><input class="form-control" min="0" type="number" value="' . esc($defaultInfo['run']['minMem']) . '" name="minMem"><span class="input-group-text">MB</span></div>

            <label class="form-label">Hide GUI</label>
            <select name="hideGui" class="form-select">
                <option ' . ($defaultInfo['run']['hideGui'] ? "selected" : "") . ' value="true">True</option>
                <option ' . ($defaultInfo['run']['hideGui'] ? "" : "selected") . ' value="false">False</option>
            </select>

            <label class="form-label">Stop command</label>
            <input class="form-control" type="text" value="' . esc($defaultInfo['run']['stopCommand']) . '" name="stopCommand">
        ';

        foreach(["mods", "plugins", "datapacks", "resourcepacks"] as $thing){
            echo '
                <label class="form-label">Allow ' . $thing . '</label>
                <select name="' . $thing . '" class="form-select">
                    <option ' . ($defaultInfo['abilities'][$thing] ? "selected" : "") . ' value="true">True</option>
                    <option ' . ($defaultInfo['abilities'][$thing] ? "" : "selected") . ' value="false">False</option>
                </select>
            ';
        }

        echo '
            <label class="form-label">Use RCON</label>
            <select name="hasRcon" class="form-select">
                <option ' . ($defaultInfo['spec']['hasRcon'] ? "selected" : "") . ' value="true">True</option>
                <option ' . ($defaultInfo['spec']['hasRcon'] ? "" : "selected") . ' value="false">False</option>
            </select>
            </details>

            <div class="mt-3">
                <a class="btn btn-outline-secondary" href="?type=' . esc(rawurlencode((string) $_GET['type']) . $nodeQuery) . '">Back</a>
                <button class="btn btn-success" type="submit">Create server</button>
            </div>
            </form>
        ';
    }
    else{
        echo "Failed to get default information";
    }
}
else{
    echo '
        <p>Creating the server, this can take a minute while it downloads...</p>

        <div id="loading">
            <div class="spinner-border spinner-border-sm text-secondary"></div>
        </div>

        <script>
            ajax("/mcservers/api/?function=createServer&noid=true&data=" + ' . jsString(html::encodeInString($_GET)) . ', "loading");
        </script>
    ';
}

echo '
        </div>
    </div>
';

html::fullend();