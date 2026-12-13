<?php
require '../../../localfiles/global.php';

html::fullhead("mcservers","All Servers",'style.css');

echo '<script src="script.v3.js"></script>';

$serverStates = customAction("mcservers", "getManagerStates", [true]);

echo '
    <div id="serverListPage">
        <div id="memoryOverview" class="listCard mb-3">
            <div class="d-flex justify-content-between align-items-baseline mb-2">
                <strong>Memory</strong>
                <span id="memoryTotalText" class="text-secondary small">Loading...</span>
            </div>
            <div class="memoryBar" id="memoryBar">
                <div id="memoryServersPart" class="memoryServers"></div>
                <div id="memoryOtherPart" class="memoryOther" title="Other programs"></div>
            </div>
            <div class="memoryLegend small mt-2">
                <span><i class="memoryDot memoryServers"></i>Minecraft servers <span id="memoryServersText" class="text-secondary"></span></span>
                <span><i class="memoryDot memoryOther"></i>Other programs <span id="memoryOtherText" class="text-secondary"></span></span>
                <span><i class="memoryDot memoryFree"></i>Free <span id="memoryFreeText" class="text-secondary"></span></span>
            </div>
        </div>
';

if(is_array($serverStates)){
    echo '<div id="serverGrid">';
    foreach($serverStates as $id => $info){
        $id = (string) $id;
        $name = isset($info['name']) && $info['name'] !== "" ? (string) $info['name'] : "Server " . $id;
        $type = isset($info['type']) ? ucfirst((string) $info['type']) : "Unknown";
        $version = isset($info['version']) ? (string) $info['version'] : "";
        $maxMem = isset($info['memory']) && is_numeric($info['memory']) ? (int) $info['memory'] : 0;
        echo '
            <div class="listCard serverCard" id="server' . esc($id) . '" data-id="' . esc($id) . '" data-name="' . esc($name) . '" data-maxmem="' . $maxMem . '">
                <div class="d-flex align-items-start gap-2">
                    <a class="serverName text-truncate" href="/mcservers/manager/?setPage=home&id=' . esc($id) . '">' . esc($name) . '</a>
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
    if($serverStates === []){
        echo '<p class="text-secondary">There are no servers yet. <a href="/mcservers/manager/create/">Create one</a>.</p>';
    }
    echo '<script>listInit(' . jsString(array_map(fn($info) => (string) ($info['state'] ?? ""), $serverStates)) . ');</script>';
}
else{
    echo '<div class="alert alert-danger">Failed to read the server information. Is the server manager running?</div>';
}
echo '</div>';

html::fullend();
