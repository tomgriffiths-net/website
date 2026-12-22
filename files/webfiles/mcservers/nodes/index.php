<?php
require '../../../localfiles/global.php';

html::fullhead("mcservers", "Nodes", "style.css");
?>
<div id="nodesPage">
    <h3>Nodes</h3>
    <p class="text-secondary">Other PCs that run their own servers. Each one is in charge of its own servers, and this PC passes on everything the website asks about them, so they show up here like any other server. To add a server to a PC, pick it on the <a class="link-light" href="/mcservers/manager/create/">Create Server</a> page.</p>

    <div id="nodesList" class="mb-4">Loading...</div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="nodeCard">
                <h5 id="nodeFormTitle">Add a PC</h5>
                <div class="mb-2">
                    <label class="form-label" for="nodeName">Name</label>
                    <input type="text" class="form-control" id="nodeName" maxlength="32" placeholder="pc2" autocomplete="off">
                    <div class="form-text">Letters, numbers, - and _. Shown on the servers list.</div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-8">
                        <label class="form-label" for="nodeAddress">Address</label>
                        <input type="text" class="form-control" id="nodeAddress" placeholder="192.168.1.20" autocomplete="off">
                    </div>
                    <div class="col-4">
                        <label class="form-label" for="nodePort">Port</label>
                        <input type="number" class="form-control" id="nodePort" value="8090" min="1" max="65535">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="nodePassword">Its communicator2 password</label>
                    <input type="password" class="form-control" id="nodePassword" autocomplete="new-password">
                    <div class="form-text" id="nodePasswordHelp">The password set with "communicator2 password" in PHP-CLI on that PC. Only a key worked out from it is saved.</div>
                </div>
                <button class="btn btn-success" id="nodeSaveButton" onclick="saveNode();">Connect and save</button>
                <button class="btn btn-outline-secondary ms-1" id="nodeCancelButton" onclick="clearNodeForm();" hidden>Cancel</button>
                <div id="nodeSaveResult" class="mt-2"></div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="nodeCard">
                <h5>Setting up a PC</h5>
                <ol class="text-secondary small mb-0">
                    <li>Install PHP-CLI with the mcservers and communicator2_server packages (mcservers 2.0.0 or newer, the same on every PC), and set its password with "communicator2 password".</li>
                    <li>Start its communicator2_server, on port 8090 unless you change it, and let that port through its firewall from this PC.</li>
                    <li>Add it here with its address and communicator2 password. Its servers can't use ids that servers on another PC already use.</li>
                    <li>For a proxy on one PC to send players to servers on another, use the address the PC has on your home network, such as 192.168.1.20, and let the servers' ports through that PC's firewall. Don't forward those ports on your router, only the proxy's.</li>
                </ol>
                <p class="text-secondary small mt-2 mb-0">communicator2 encrypts what the PCs send each other (with PHP's sodium extension) and never sends the password itself.</p>
            </div>
        </div>
    </div>
</div>
<script src="script.js"></script>
<?php
html::fullend();
