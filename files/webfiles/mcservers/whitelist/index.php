<?php
require '../../../localfiles/global.php';

html::fullhead("mcservers", "Whitelists", "style.css");
?>
<div id="whitelistPage">
    <h3>Whitelists</h3>
    <p class="text-secondary">Players are added with their real account, so it works on servers behind a proxy too. A running server reads its whitelist again straight away, and with the whitelist on, a player taken off it is kicked.</p>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card text-bg-dark border-secondary">
                <div class="card-body">
                    <h5 class="card-title">Add or change a player</h5>
                    <div class="input-group mb-2">
                        <input type="text" class="form-control" id="whitelistPlayer" placeholder="Player name or UUID" spellcheck="false" autocomplete="off" maxlength="36">
                        <button class="btn btn-outline-light" id="whitelistLookupButton" onclick="whitelistLookup();">Find</button>
                    </div>
                    <div id="whitelistFound" class="mb-2"></div>
                    <div id="whitelistPlayerServers" hidden>
                        <div class="mb-1">On the whitelist of:</div>
                        <div id="whitelistServerTicks" class="mb-2"></div>
                        <button class="btn btn-sm btn-outline-secondary me-1" onclick="whitelistTickAll(true);">Tick all</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="whitelistTickAll(false);">Untick all</button>
                        <div class="mt-3">
                            <button class="btn btn-success" id="whitelistSaveButton" onclick="whitelistSavePlayer();">Save</button>
                            <button class="btn btn-outline-secondary ms-1" onclick="whitelistClearEditor();">Cancel</button>
                        </div>
                    </div>
                    <div id="whitelistSaveResult" class="mt-2"></div>
                </div>
            </div>

            <h5 class="mt-4">Servers</h5>
            <p class="text-secondary small mb-2">With a whitelist off, anyone can join that server.</p>
            <div id="whitelistServers">Loading...</div>
        </div>
        <div class="col-lg-7">
            <div class="d-flex align-items-center mb-2">
                <h5 class="mb-0 me-3">Players</h5>
                <input type="search" class="form-control form-control-sm" id="whitelistFilter" placeholder="Filter by player or server" style="max-width:260px;" oninput="renderWhitelistPlayers();">
            </div>
            <div id="whitelistPlayers">Loading...</div>
        </div>
    </div>
</div>
<script src="script.js"></script>
<?php
html::fullend();
