<?php
require '../../localfiles/global.php';

$packages = runFunctionWithArgs('pkgmgr::getLoadedPackages');
if(!isset($packages['watchfolder'])){
    html::loadurl("/");
}

html::fullhead("watchfolder", "Folder watchers");



html::fullend();