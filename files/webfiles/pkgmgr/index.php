<?php
require '../../localfiles/global.php';

$packages = runFunctionWithArgs('pkgmgr::getLoadedPackages');

html::fullhead("pkgmgr","Packages");

echo '<span>';

$packages = is_array($packages) ? $packages : [];
ksort($packages);

foreach($packages as $packageId => $packageVersion){
    echo esc($packageId . " v" . $packageVersion) . "<br>";
}

echo '</span>';

html::fullend();

?>