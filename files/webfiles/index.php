<?php
require '../localfiles/global.php';

$packages = runFunctionWithArgs('pkgmgr::getLoadedPackages');

html::fullhead("main","Home", 'style.css');

echo '<div class="container" style="margin-top:30px;"><div class="row g-4 justify-content-center">';

// Package => [label, function, whether to count what it returns], all asked for at once.
$statCards = [
    "apachemgr"        => ["Apache servers", "apachemgr::listServers", true],
    "conductor_server" => ["Pending jobs", "conductor_server::numberOfJobs", false],
    "hyper_v"          => ["Virtual machines", "hyper_v::listVms", true],
    "mcservers"        => ["Minecraft servers", "mcservers::allServers", true],
    "watchfolder"      => ["Active watchers", "watchfolder::getActiveWatcherCount", false],
    "website"          => ["Websites", "website::numberOfSites", false],
];
$packages = is_array($packages) ? $packages : [];
$statCards = array_intersect_key($statCards, $packages);
$statValues = runFunctionsWithArgs(array_map(fn($card) => [$card[1], []], $statCards));
$statCards["pkgmgr"] = ["Packages installed", null, false];
$statValues["pkgmgr"] = count($packages);

foreach($statCards as $package => [$label, $function, $countIt]){
    $value = $statValues[$package];
    $value = $countIt ? (is_array($value) ? count($value) : 0) : (int) $value;

    echo '
        <div class="col-12 col-md-4 col-lg-2" onclick="window.location.href=\'/' . $package . '/\'">
            <div class="card-stat">
                <div class="number">' . $value . '</div>
                <div class="label">' . $label . '</div>
                <div class="small opacity-50">(' . $package . ')</div>
            </div>
        </div>
    ';
}

echo '</div></div>';

html::fullend();