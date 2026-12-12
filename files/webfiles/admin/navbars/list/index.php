<?php
require '../../../../localfiles/global.php';

html::fullhead("main", "Navbars list");

foreach(glob($localDir . "/headers/*.json") as $header){
    $header = basename($header);
    $header = substr($header,0,strripos($header,"."));
    echo '<a class="link" href="../edit/?id=' . esc(rawurlencode($header)) . '">' . esc($header) . '</a><br>';
}

html::fullend();