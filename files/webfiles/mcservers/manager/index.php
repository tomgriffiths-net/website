<?php
require '../../../localfiles/global.php';

if(!isset($_GET["id"])){
    html::loadurl("/mcservers/list/");
}
$id = $_GET["id"];
if(!website_mcservers::validateId($id)){
    html::loadurl("/mcservers/list/");
}

$serverInfo = website_mcservers::serverInfo($id);
if(!is_array($serverInfo)){
    // A server still being made in the background has its own page until it is ready.
    $creation = customAction("mcservers", "creationStatus", [$id]);
    if(is_array($creation) && in_array($creation['status'] ?? "", ["creating", "failed"], true)){
        html::loadurl("/mcservers/manager/create/?creating=" . $id);
    }
}

html::fullhead("mcservers","Edit Server","style.css?v=4");

$serverDir = str_replace("\\", "/", (string) customAction("mcservers", "serverDir", [$id]));
// Servers on another PC have their files there, the file viewer asks that PC.
$serverNode = customAction("mcservers", "serverNode", [$id]);
$serverNode = is_string($serverNode) ? $serverNode : "";

?>

<div id="sidebar">
    <div id="sidebarHeader">
        <div id="sidebarServerName" class="text-truncate"><?php echo esc(is_array($serverInfo) && ($serverInfo['name'] ?? "") !== "" ? (string) $serverInfo['name'] : "Server " . $id); ?></div>
        <div class="small text-secondary text-truncate"><?php echo esc("Server " . $id . (is_array($serverInfo) ? " · " . serverTypeName((string) ($serverInfo['version']['type'] ?? "")) . " " . ($serverInfo['version']['version'] ?? "") : "")); ?></div>
        <?php if($serverNode !== ""){ echo '<div class="small text-secondary text-truncate"><i class="bi bi-pc-display"></i> On ' . esc($serverNode) . '</div>'; } ?>
        <?php if(!is_array($serverInfo)){ echo '<div class="small text-danger">' . ($serverNode !== "" ? esc($serverNode) . " can't be reached" : "This server couldn't be read") . '</div>'; } ?>
    </div>
    <div data-page="home" onclick="setContentPage('home');">
        <img src="<?php echo $filesUrl; ?>/img/house.webp">
        <a>Home</a>
    </div>
    <div data-page="players" onclick="setContentPage('players');">
        <img src="<?php echo $filesUrl; ?>/img/players.svg">
        <a>Players</a>
    </div>
    <div data-page="settings" onclick="setContentPage('settings');">
        <img src="<?php echo $filesUrl; ?>/img/sliders.svg">
        <a>Settings</a>
    </div>
    <div data-page="runtime" onclick="setContentPage('runtime');">
        <img src="<?php echo $filesUrl; ?>/img/bash.png">
        <a>Run</a>
    </div>
    <?php
        if($serverInfo['abilities']['datapacks'] === true){
            echo '
                <div data-page="datapacks" onclick="setContentPage(\'datapacks\');">
                    <img src="' . $filesUrl . '/img/html-code.svg">
                    <a>Datapacks</a>
                </div>
            ';
        }
        if($serverInfo['abilities']['resourcepacks'] === true){
            echo '
                <div data-page="resourcepacks" onclick="setContentPage(\'resourcepacks\');">
                    <img src="' . $filesUrl . '/img/zip-file.svg">
                    <a>Resourcepacks</a>
                </div>
            ';
        }
        if($serverInfo['abilities']['mods'] === true){
            echo '
                <div data-page="mods" onclick="setContentPage(\'mods\');">
                    <img src="' . $filesUrl . '/img/modification.svg">
                    <a>Mods</a>
                </div>
            ';
        }
        if(($serverInfo['version']['type'] ?? "") === "velocity"){
            echo '
                <div data-page="proxy" onclick="setContentPage(\'proxy\');">
                    <img src="' . $filesUrl . '/img/routes.svg">
                    <a>Proxy</a>
                </div>
            ';
        }
        if($serverInfo['abilities']['plugins'] === true){
            echo '
                <div data-page="plugins" onclick="setContentPage(\'plugins\');">
                    <img src="' . $filesUrl . '/img/puzzle-piece.png">
                    <a>Plugins</a>
                </div>
            ';
        }
    ?>
    <div data-page="backups" onclick="setContentPage('backups');">
        <img src="<?php echo $filesUrl; ?>/img/back-clock.png">
        <a>Backups</a>
    </div>
    <div data-page="actions" onclick="setContentPage('actions');">
        <img src="<?php echo $filesUrl; ?>/img/settings.svg">
        <a>Actions</a>
    </div>
    <div data-page="files" onclick="<?php echo esc('showFileViewer(' . jsString($serverDir) . ', ' . jsString($serverNode) . ');'); ?>">
        <img src="<?php echo $filesUrl; ?>/img/folder.png">
        <a>Files</a>
    </div>
    
    <span id="contentPageName" hidden></span>
    <span id="globalServerId" hidden><?php echo $id; ?></span>
</div>

<div id="content">
</div>

<script src="script.v9.js"></script>

<?php

if(isset($_GET['setPage'])){
    echo '<script>setContentPage(' . jsString(trim((string) $_GET['setPage'])) . ', ' . jsString(isset($_GET['applied']) ? "&applied=1" : "") . '); history.pushState(null, "", "/mcservers/manager/?id=' . $id . '");</script>';
}


html::fullend();