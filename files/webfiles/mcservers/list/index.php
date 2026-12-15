<?php
require '../../../localfiles/global.php';

html::fullhead("mcservers","All Servers",'style.css?v=4');

echo '<script src="script.v6.js"></script>';

$serverStates = customAction("mcservers", "getManagerStates", [true]);
$nodes = customAction("mcservers", "listNodes", []);
if(!is_array($nodes)){
    $nodes = [['name' => "", 'label' => "This PC", 'reachable' => true]];
}
$multiplePcs = count($nodes) > 1;

echo '<div id="serverListPage">';

if(!is_array($serverStates)){
    echo '<div class="alert alert-danger">Failed to read the server information. Is the server manager running?</div></div>';
    html::fullend();
    exit;
}

// One section per PC: its memory and its servers.
foreach($nodes as $pc){
    $nodeName = (string) $pc['name'];
    $servers = array_filter($serverStates, fn($info) => (string) ($info['node'] ?? "") === $nodeName);
    echo '<section class="pcSection" data-node="' . esc($nodeName) . '">';
    echo '
        <div class="listCard memoryCard mb-3">
            <div class="d-flex justify-content-between align-items-baseline mb-2">
                <strong>' . ($multiplePcs ? '<i class="bi bi-pc-display me-1"></i>' . esc((string) $pc['label']) : 'Memory') . '</strong>
                <span class="memoryTotalText text-secondary small">' . ($pc['reachable'] ? 'Loading...' : "Can't be reached") . '</span>
            </div>
            <div class="memoryBar">
                <div class="memoryServersPart memoryServers"></div>
                <div class="memoryOtherPart memoryOther" title="Other programs"></div>
            </div>
            <div class="memoryLegend small mt-2">
                <span><i class="memoryDot memoryServers"></i>Minecraft servers <span class="memoryServersText text-secondary"></span></span>
                <span><i class="memoryDot memoryOther"></i>Other programs <span class="memoryOtherText text-secondary"></span></span>
                <span><i class="memoryDot memoryFree"></i>Free <span class="memoryFreeText text-secondary"></span></span>
            </div>
        </div>
    ';
    echo '<div class="serverGrid">';
    foreach($servers as $id => $info){
        $id = (string) $id;
        $name = isset($info['name']) && $info['name'] !== "" ? (string) $info['name'] : "Server " . $id;
        $type = isset($info['type']) ? serverTypeName((string) $info['type']) : "Unknown";
        $version = isset($info['version']) ? (string) $info['version'] : "";
        $maxMem = isset($info['memory']) && is_numeric($info['memory']) ? (int) $info['memory'] : 0;
        echo '
            <div class="listCard serverCard" id="server' . esc($id) . '" data-id="' . esc($id) . '" data-name="' . esc($name) . '" data-maxmem="' . $maxMem . '">
                <div class="d-flex align-items-start gap-2">
                    <a class="serverName text-truncate" href="' . esc(($info['state'] ?? "") === "installing" ? "/mcservers/manager/create/?creating=" . $id : "/mcservers/manager/?setPage=home&id=" . $id) . '">' . esc($name) . '</a>
                    <span class="badge text-bg-secondary ms-auto">' . esc($id) . '</span>
                </div>
                <div class="text-secondary small mb-2">' . esc(trim($type . " " . $version)) . '</div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge stateBadge" id="server' . esc($id) . 'state"></span>
                    <span class="small text-secondary serverMemory" id="server' . esc($id) . 'memory"></span>
                    <button class="btn btn-sm ms-auto stateButton" id="server' . esc($id) . 'statebutton" onclick="' . esc('changeState(' . jsString($id) . ');') . '"></button>
                </div>
            </div>
        ';
    }
    echo '</div>';
    if($servers === []){
        echo '<p class="text-secondary">' . ($nodeName === "" && !$multiplePcs ? 'There are no servers yet. <a href="/mcservers/manager/create/">Create one</a>.' : 'No servers on this PC.') . '</p>';
    }
    echo '</section>';
}
// Deleted servers whose ids aren't given to new servers yet, filled in by showRetired().
echo '
    <section id="retiredSection" class="mt-4" hidden>
        <h5>Deleted servers</h5>
        <p class="text-secondary small">Their ids aren\'t given to new servers, so a new server doesn\'t take on their backups. An id can be freed once its backups are deleted.</p>
        <div id="retiredList" class="serverGrid"></div>
    </section>
';
echo '<script>listInit(' . jsString(array_map(fn($info) => (string) ($info['state'] ?? ""), $serverStates)) . '); showRetired();</script>';
echo '</div>';

html::fullend();
