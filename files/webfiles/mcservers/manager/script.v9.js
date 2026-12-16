let serverId = document.getElementById('globalServerId').textContent;
let consoleCursor = 0;          // the console line number shown up to, the home page sets it back to 0 when it is shown
let consoleGeneration = 0;      // goes up each time the home page is shown, so replies to requests from before are ignored
let commandHistory = [];
let commandHistoryIndex = 0;
const consoleMaxLines = 2000;
let serverInfo = JSON.parse(ajax_mcserver('/mcservers/api/?function=serverInfo&id=' + serverId));

function setContentPage(pageName, extraQuery=""){
    document.getElementById('contentPageName').textContent = pageName;
    // The sidebar item of the page (or of the page it belongs to, such as mods for mods_addnew) is highlighted.
    let section = pageName.replace(/_addnew$/, "").replace(/^runtime_serverproperties$/, "runtime").replace(/^update$/, "actions");
    for(let item of document.querySelectorAll('#sidebar [data-page]')){
        item.classList.toggle('active', item.dataset.page === section);
    }
    ajax('/mcservers/api/?function=manager_page_' + encodeURIComponent(pageName) + '&id=' + serverId + extraQuery,'content');
}
function currentPage(){
    let page = document.getElementById('contentPageName');
    if(page){
        return page.textContent;
    }
    return "";
}

//

function ajax_mcserver(url){
    const xhttp = new XMLHttpRequest();
    xhttp.open("GET", url, false);
    xhttp.send();
    return xhttp.responseText;
}
function updateServerStats(){
    if(currentPage() !== "home"){
        setTimeout(updateServerStats, 1000);
        return;
    }

    // Asked for without freezing the page, and the next update is always scheduled, even if this one fails.
    const generation = consoleGeneration;
    fetch('/mcservers/api/?function=serverStats&id=' + serverId + '&since=' + consoleCursor)
        .then(response => response.json())
        .then(stats => {
            if(!stats.error && currentPage() === "home" && generation === consoleGeneration){
                showServerStats(stats);
            }
        })
        .catch(error => console.log("Failed to get server stats: " + error))
        .finally(() => setTimeout(updateServerStats, 1000));
}
const homeStateLooks = {
    stopped: {text: "Start Server", className: "btn-success"},
    starting: {text: "Starting...", className: "btn-warning", busy: true},
    online: {text: "Stop Server", className: "btn-danger"},
    stopping: {text: "Stopping...", className: "btn-warning", busy: true},
    backup: {text: "Backing up", className: "btn-info", busy: true},
    moving: {text: "Moving to another PC", className: "btn-info", busy: true},
    restoring: {text: "Restoring a backup", className: "btn-info", busy: true},
    updating: {text: "Updating", className: "btn-info", busy: true}
};
function formatMB(mb){
    return mb >= 1024 ? (mb / 1024).toFixed(1) + " GB" : Math.round(mb) + " MB";
}
function setUsageBar(bar, percent){
    bar.style.width = Math.min(100, Math.max(0, percent)) + "%";
    bar.classList.toggle('bg-success', percent <= 75);
    bar.classList.toggle('bg-warning', percent > 75 && percent <= 90);
    bar.classList.toggle('bg-danger', percent > 90);
}
function setHomeState(state){
    let statebutton = document.getElementById('statebutton');
    let look = homeStateLooks[state] || {text: "Unknown", className: "btn-secondary", busy: true};
    statebutton.dataset.state = state;
    statebutton.className = "btn " + look.className;
    statebutton.textContent = look.text;
    statebutton.disabled = Boolean(look.busy);
}
function showServerStats(stats){
    let memoryUsageBar = document.getElementById('servermemoryusage');
    if(!memoryUsageBar){
        return;
    }
    let maxMem = serverInfo && serverInfo['run'] ? serverInfo['run']['maxMem'] || 0 : 0;
    let memory = stats['memory'] || 0;
    setUsageBar(memoryUsageBar, maxMem ? memory / maxMem * 100 : 0);
    document.getElementById('servermemorytext').textContent = formatMB(memory) + (maxMem ? " / " + formatMB(maxMem) : "");
    setUsageBar(document.getElementById('servercpuusage'), stats['cpu'] || 0);
    document.getElementById('servercputext').textContent = Math.round(stats['cpu'] || 0) + "%";
    setHomeState(stats['state']);

    let job = stats['backupJob'] || null;
    let state = stats['state'];
    document.getElementById('homepage_backupButton').disabled = (job !== null || !["stopped", "online"].includes(state));
    document.getElementById('homepage_scheduleBackupButton').disabled = (job !== null || !["stopped", "online", "starting"].includes(state));
    document.getElementById('homepage_killButton').disabled = (state == "stopped");
    showBackupStatus(job);

    // Commands go to the server whenever its process is running, so it can be sent commands while starting or stopping too.
    let canSendCommand = ["starting", "online", "stopping"].includes(state);
    let commandInput = document.getElementById('homepage_commandInput');
    commandInput.disabled = !canSendCommand;
    commandInput.placeholder = canSendCommand ? "Type a command" : "Server not running";
    document.getElementById('homepage_commandButton').disabled = !canSendCommand;

    addConsoleLines(stats['consoleLines'] || []);
    if(stats['consoleCursor'] !== null && stats['consoleCursor'] !== undefined){
        consoleCursor = stats['consoleCursor'];
    }
}
function addConsoleLines(lines){
    if(lines.length === 0){
        return;
    }
    let eventLog = document.getElementById('homepage_eventLog');
    let eventLogText = document.getElementById('homepage_eventLogText');
    let atBottom = eventLog.scrollTop + eventLog.clientHeight + 10 > eventLog.scrollHeight;

    // The lines arrive already made safe to show by the server, each one is its own element so old ones can be removed.
    eventLogText.insertAdjacentHTML('beforeend', lines.map(line => '<div>' + line + '</div>').join(''));
    while(eventLogText.childElementCount > consoleMaxLines){
        eventLogText.firstElementChild.remove();
    }

    if(atBottom){
        eventLog.scrollTo(0, eventLog.scrollHeight);
    }
}
function showBackupStatus(job){
    let status = document.getElementById('homepage_backupStatus');
    let cancelButton = document.getElementById('homepage_cancelBackupButton');
    let text = "";
    if(job){
        if(job['kind'] === "restart"){
            status.textContent = job['phase'] === "waiting" ? "Restart in " + job['secondsLeft'] + "s" : "Restarting";
            cancelButton.style.display = job['phase'] === "waiting" ? "" : "none";
            return;
        }
        if(job['kind'] === "restore" || job['kind'] === "update"){
            status.textContent = job['kind'] === "restore" ? restorePhaseText(job) : updatePhaseText(job);
            cancelButton.style.display = (job['phase'] === "waiting" || job['phase'] === "queued") ? "" : "none";
            return;
        }
        let what = (job['auto'] ? "Automatic backup " : "Backup ") + job['name'];
        if(job['phase'] === "waiting"){
            let left = job['secondsLeft'];
            let minutes = Math.floor(left / 60);
            let seconds = left % 60;
            text = what + " in " + (minutes > 0 ? minutes + "m " : "") + seconds + "s";
        }
        else if(job['phase'] === "queued"){
            text = what + (job['waitingForAnotherBackup'] ? " is waiting for another server's backup to finish" : " is starting");
        }
        else if(job['phase'] === "stopping"){
            text = "Stopping the server for " + what.charAt(0).toLowerCase() + what.slice(1);
        }
        else if(job['phase'] === "backup"){
            text = "Making " + what.charAt(0).toLowerCase() + what.slice(1);
        }
    }
    status.textContent = text;
    cancelButton.style.display = (job && (job['phase'] === "waiting" || job['phase'] === "queued")) ? "" : "none";
}
function changeState(){
    const statebutton = document.getElementById('statebutton');
    let state = statebutton.dataset.state;
    if(state === "online"){
        setHomeState("stopping");
        fetch('/mcservers/api/?function=stop_server&id=' + serverId);
    }
    else if(state === "stopped"){
        setHomeState("starting");
        fetch('/mcservers/api/?function=start_server&id=' + serverId);
    }
}
// Copies text, also where the clipboard API isn't allowed (pages not on https or localhost).
function copyText(text, button){
    let done = () => {
        if(button){
            let old = button.innerHTML;
            button.textContent = "Copied";
            setTimeout(() => button.innerHTML = old, 1500);
        }
    };
    if(navigator.clipboard && window.isSecureContext){
        navigator.clipboard.writeText(text).then(done);
        return;
    }
    let area = document.createElement('textarea');
    area.value = text;
    area.style.position = "fixed";
    area.style.opacity = "0";
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    area.remove();
    done();
}
function filterProperties(text){
    text = text.trim().toLowerCase();
    for(let row of document.querySelectorAll('.propertyRow')){
        row.hidden = text !== "" && !row.textContent.toLowerCase().includes(text) && !row.dataset.name.includes(text);
    }
}
//
setContentPage("home");
setTimeout(updateServerStats, 1000);

//

function apiAction(url, onDone){
    fetch(url)
        .then(response => response.json())
        .then(result => onDone(result && result.success ? null : ((result && result.error) || "It didn't work")))
        .catch(error => onDone("Failed to contact the website: " + error));
}
function backupServer(){
    apiAction('/mcservers/api/?function=backup_server&id=' + serverId, error => {
        if(error){
            alert("Backup failed to start: " + error);
        }
    });
}
function openScheduleBackup(){
    document.getElementById('scheduleBackupError').textContent = "";
    scheduleBackupMinutesChanged();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('scheduleBackupModal')).show();
}
function scheduleBackupMinutesChanged(){
    let minutes = Number(document.getElementById('scheduleBackupMinutes').value);
    let when = minutes >= 1 ? "in " + minutes + " minute" + (minutes === 1 ? "" : "s") : "now";
    document.getElementById('scheduleBackupMessage').placeholder = "The server is restarting for a backup " + when;
}
function submitScheduleBackup(){
    let minutes = document.getElementById('scheduleBackupMinutes').value;
    let message = document.getElementById('scheduleBackupMessage').value;
    let name = document.getElementById('scheduleBackupName').value.trim();
    let errorText = document.getElementById('scheduleBackupError');

    if(minutes === "" || isNaN(minutes) || Number(minutes) < 0){
        errorText.textContent = "Enter how many minutes from now to back up, 0 for now.";
        return;
    }
    if(name !== "" && !/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/.test(name)){
        errorText.textContent = "The backup name can only have letters, numbers, - and _.";
        return;
    }

    let url = '/mcservers/api/?function=schedule_backup&id=' + serverId + '&minutes=' + encodeURIComponent(minutes) + '&message=' + encodeURIComponent(message) + '&name=' + encodeURIComponent(name);
    apiAction(url, error => {
        if(error){
            errorText.textContent = error;
            return;
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('scheduleBackupModal')).hide();
        document.getElementById('scheduleBackupMessage').value = "";
        document.getElementById('scheduleBackupName').value = "";
    });
}
function cancelBackup(){
    apiAction('/mcservers/api/?function=cancel_backup&id=' + serverId, error => {
        if(error){
            alert("Couldn't cancel the backup: " + error);
        }
    });
}
function killServer(){
    if(!confirm("Kill server " + serverId + "?\n\nIt is stopped straight away without saving, so recent changes to the world can be lost. Use Stop Server unless it isn't responding.")){
        return;
    }
    ajax_mcserver('/mcservers/api/?function=kill_server_yesiamsure&id=' + serverId);
}
function sendCommand(){
    let input = document.getElementById('homepage_commandInput');
    let command = input.value;
    if(command.trim() === "" || input.disabled){
        return;
    }
    if(commandHistory[commandHistory.length - 1] !== command){
        commandHistory.push(command);
    }
    commandHistoryIndex = commandHistory.length;
    input.value = "";
    fetch('/mcservers/api/?function=sendCommand&id=' + serverId + '&command=' + encodeInString(command));
}
function commandKeyDown(event){
    let input = event.target;
    if(event.key === "Enter"){
        event.preventDefault();
        sendCommand();
    }
    else if(event.key === "ArrowUp" && commandHistoryIndex > 0){
        event.preventDefault();
        commandHistoryIndex--;
        input.value = commandHistory[commandHistoryIndex];
    }
    else if(event.key === "ArrowDown" && commandHistoryIndex < commandHistory.length){
        event.preventDefault();
        commandHistoryIndex++;
        input.value = commandHistory[commandHistoryIndex] ?? "";
    }
}

//

let modrinthContentType = "mod";
const modrinthContentSearchDebounced = debounce(function() {modrinthContentSearch()}, 500);
window.modrinthContentSearchDebounced = modrinthContentSearchDebounced;
function setModrinthContentType(type){
    let types = ["mod", "modpack", "plugin", "resourcepack", "datapack"];
    if(types.includes(type)){
        modrinthContentType = type;
    }
    else{
        console.log("Invalid modrinth content type.");
    }
}

function modrinthContentSearch(){
    var query = document.getElementById('modrinthContentSearchBar').value;
    ajax('/mcservers/api/?function=modrinthContentSearch&id=' + serverId + '&type=' + modrinthContentType + '&query=' + encodeURIComponent(query),'modrinthContentSearchResults',0);
}
function modrinthBackToSearch(){
    let bar = document.getElementById('modrinthContentSearchBar');
    bar.disabled = false;
    bar.value = "";
    document.getElementById('modrinthContentSearchButton').disabled = false;
    modrinthContentSearch();
}
function modrinthContentLoadResultVersions(projectId,projectNameEncoded){
    document.getElementById('modrinthContentSearchButton').disabled = true;
    document.getElementById('modrinthContentSearchBar').disabled = true;
    document.getElementById('modrinthContentSearchBar').value = decodeInString(projectNameEncoded);
    ajax('/mcservers/api/?function=modrinthContentLoadResultVersions&id=' + serverId + '&projectId=' + encodeURIComponent(projectId) + '&type=' + modrinthContentType,'modrinthContentSearchResults',0);
}
function modrinthContentApply(projectId, projectVersion){
    ajax('/mcservers/api/?function=modrinthContentApply&id=' + serverId + '&projectId=' + encodeURIComponent(projectId) + '&projectVersion=' + encodeURIComponent(projectVersion) + '&type=' + modrinthContentType,'modrinthContentSearchResults',0);
    setTimeout(() => {
        document.getElementById('modrinthContentSearchButton').disabled = false;
        document.getElementById('modrinthContentSearchBar').disabled = false;
        document.getElementById('modrinthContentSearchBar').value = "";
    }, 500);
}

function updateVersions(type, min=null, includeMin=false, select=null){
    let url = "/mcservers/api/?function=listVersions&noid=true&type=" + encodeURIComponent(type);

    const channels = document.getElementById("channels");
    if(channels){
        url += "&channel=" + encodeURIComponent(channels.value);
    }

    if(min){
        url += "&min=" + encodeURIComponent(min) + (includeMin ? "&includemin=1" : "");
    }
    if(select){
        url += "&select=" + encodeURIComponent(select);
    }

    ajax(url, "versions");
}
function updateSpecialVersions(type){
    if(document.getElementById("versions").value === ""){
        document.getElementById("specialversions").replaceChildren();
        return;
    }
    let url = "/mcservers/api/?function=listSpecialVersions&noid=true&type=" + encodeURIComponent(type) + "&version=" + encodeURIComponent(document.getElementById("versions").value);

    const channels = document.getElementById("channels");
    if(channels){
        url += "&channel=" + encodeURIComponent(channels.value);
    }
    // The update page: the server's own version only lists its build and newer ones, as versions older than its own aren't listed either.
    if(updateCurrent && document.getElementById("updateButton")){
        url += "&minbuildversion=" + encodeURIComponent(updateCurrent.version) + "&minbuild=" + encodeURIComponent(updateCurrent.build);
    }

    ajax(url, "specialversions");
}
// The server's version and build, set by the update page.
let updateCurrent = null;
// Proxy page (Velocity servers)

let proxyData = null;
const proxyFixLabels = {
    proxyForwardingMode: "Set it to modern",
    proxySecret: "Make one",
    proxyOnlineMode: "Turn it on",
    proxyAddresses: "Update it",
    onlineMode: "Turn it off",
    serverIp: "Set it",
    installPcf: "Install it from Modrinth",
    pcfConfig: "Set it",
    paperVelocity: "Set it",
    spigotBungeecord: "Turn it off",
    restart: "Restart now"
};

function makeElement(tag, className, text){
    let element = document.createElement(tag);
    if(className){
        element.className = className;
    }
    if(text !== undefined){
        element.textContent = text;
    }
    return element;
}
function proxyPageInit(data){
    proxyData = data;
    proxySavedHostnames = data.routes.map(route => route.hostname.toLowerCase());
    renderProxyRoutes();
    renderProxyDefault();
    renderProxyOthers();
    loadProxyChecks();
}
function proxyServerSelect(selected, noneLabel){
    let select = makeElement('select', 'form-select form-select-sm');
    if(noneLabel !== null){
        let none = makeElement('option', '', noneLabel);
        none.value = "";
        select.appendChild(none);
    }
    let found = false;
    for(let server of proxyData.servers){
        let option = makeElement('option', '', server.label);
        option.value = server.ref;
        if(server.ref === selected){
            option.selected = true;
            found = true;
        }
        select.appendChild(option);
    }
    // A server that no longer exists stays shown, so saving doesn't quietly change the route.
    if(selected && !found){
        let missing = makeElement('option', '', selected + " (not found)");
        missing.value = selected;
        missing.selected = true;
        select.appendChild(missing);
    }
    return select;
}
function renderProxyRoutes(){
    let rows = document.getElementById('proxyRoutesRows');
    rows.replaceChildren();
    proxyData.routes.forEach((route, index) => {
        let row = makeElement('tr');
        row.dataset.index = index;

        let hostname = makeElement('input', 'form-control form-control-sm proxyHostname');
        hostname.type = "text";
        hostname.placeholder = "mc046.example.com";
        hostname.spellcheck = false;
        hostname.value = route.hostname;
        let cell = makeElement('td');
        cell.appendChild(hostname);
        row.appendChild(cell);

        cell = makeElement('td');
        cell.appendChild(proxyServerList(route.servers, false));
        row.appendChild(cell);

        let remove = makeElement('button', 'btn btn-sm btn-outline-danger', "Remove");
        remove.onclick = () => {
            proxyData.routes = readProxyRoutes();
            proxyData.routes.splice(index, 1);
            renderProxyRoutes();
        };
        cell = makeElement('td', 'text-end text-nowrap');
        if(proxyData.cloudflare){
            let dns = makeElement('button', 'btn btn-sm btn-outline-info me-1 proxyDnsButton', "DNS");
            dns.title = "Check this address in Cloudflare's DNS";
            dns.onclick = () => {
                let name = hostname.value.trim().toLowerCase();
                if(name !== ""){
                    showDnsPopup([name], false);
                }
            };
            cell.appendChild(dns);
        }
        cell.appendChild(remove);
        row.appendChild(cell);

        rows.appendChild(row);
    });
    if(proxyData.routes.length === 0){
        let row = makeElement('tr');
        let cell = makeElement('td', 'text-secondary', "No routes yet.");
        cell.colSpan = 3;
        row.appendChild(cell);
        rows.appendChild(row);
    }
}
// An ordered list of servers: Velocity tries the first, then the next if it isn't running or turns the player away.
function proxyServerList(servers, allowEmpty){
    let list = makeElement('div', 'proxyServerList');
    let items = makeElement('div', 'proxyServerListItems');
    list.appendChild(items);

    let updateButtons = () => {
        let rows = items.querySelectorAll('.proxyServerListItem');
        rows.forEach((row, index) => {
            row.querySelector('.proxyListUp').disabled = index === 0;
            row.querySelector('.proxyListDown').disabled = index === rows.length - 1;
            row.querySelector('.proxyListRemove').disabled = !allowEmpty && rows.length === 1;
            row.querySelector('.proxyListOrder').textContent = index === 0 ? "First" : "Then";
        });
        empty.hidden = rows.length > 0;
    };
    let addItem = (ref) => {
        let row = makeElement('div', 'proxyServerListItem input-group input-group-sm');
        row.appendChild(makeElement('span', 'input-group-text proxyListOrder'));
        let select = proxyServerSelect(ref, null);
        select.classList.add('proxyListServer');
        row.appendChild(select);

        let up = makeElement('button', 'btn btn-outline-secondary proxyListUp', "\u2191");
        up.title = "Try this one earlier";
        up.onclick = () => { items.insertBefore(row, row.previousElementSibling); updateButtons(); };
        let down = makeElement('button', 'btn btn-outline-secondary proxyListDown', "\u2193");
        down.title = "Try this one later";
        down.onclick = () => { items.insertBefore(row.nextElementSibling, row); updateButtons(); };
        let remove = makeElement('button', 'btn btn-outline-danger proxyListRemove', "\u00d7");
        remove.title = "Remove from the list";
        remove.onclick = () => { row.remove(); updateButtons(); };
        for(let button of [up, down, remove]){
            button.type = "button";
            row.appendChild(button);
        }
        items.appendChild(row);
    };

    let empty = makeElement('div', 'text-secondary small mb-1', allowEmpty ? "None, players are turned away." : "");
    list.appendChild(empty);
    for(let ref of servers){
        addItem(ref);
    }
    if(!allowEmpty && servers.length === 0){
        addItem(proxyData.servers.length ? proxyData.servers[0].ref : "");
    }

    let add = makeElement('button', 'btn btn-sm btn-outline-light proxyListAdd', servers.length || !allowEmpty ? "Add a server to try next" : "Add a server");
    add.type = "button";
    add.onclick = () => {
        // Suggest a server that isn't in the list yet.
        let used = Array.from(items.querySelectorAll('.proxyListServer')).map(select => select.value);
        let next = proxyData.servers.find(server => !used.includes(server.ref));
        addItem(next ? next.ref : (proxyData.servers.length ? proxyData.servers[0].ref : ""));
        add.textContent = "Add a server to try next";
        updateButtons();
    };
    list.appendChild(add);
    updateButtons();
    return list;
}
function readServerList(list){
    return Array.from(list.querySelectorAll('.proxyListServer')).map(select => select.value).filter(ref => ref !== "");
}
function renderProxyDefault(){
    let holder = document.getElementById('proxyDefault');
    let list = proxyServerList(proxyData.default, true);
    list.id = "proxyDefaultList";
    holder.replaceChildren(list);
}
function renderProxyOthers(){
    let holder = document.getElementById('proxyOthers');
    holder.replaceChildren();
    if(proxyData.others.length === 0){
        return;
    }
    holder.appendChild(makeElement('h5', '', "Other servers in velocity.toml"));
    holder.appendChild(makeElement('p', 'text-secondary mb-2', "No route uses these, but players can still reach them with the /server command. Untick one to remove it when saving."));
    for(let other of proxyData.others){
        let line = makeElement('div', 'form-check');
        let box = makeElement('input', 'form-check-input proxyKeep');
        box.type = "checkbox";
        box.checked = true;
        box.value = other.name;
        box.id = "proxyKeep_" + other.name;
        let label = makeElement('label', 'form-check-label', other.name + " (" + other.address + ")");
        label.htmlFor = box.id;
        line.appendChild(box);
        line.appendChild(label);
        holder.appendChild(line);
    }
}
function addProxyRoute(){
    proxyData.routes = readProxyRoutes();
    proxyData.routes.push({hostname: "", servers: []});
    renderProxyRoutes();
    let inputs = document.querySelectorAll('#proxyRoutesRows .proxyHostname');
    if(inputs.length){
        inputs[inputs.length - 1].focus();
    }
}
function readProxyRoutes(){
    let routes = [];
    for(let row of document.querySelectorAll('#proxyRoutesRows tr')){
        let hostname = row.querySelector('.proxyHostname');
        if(!hostname){
            continue;
        }
        routes.push({
            hostname: hostname.value.trim(),
            servers: readServerList(row.querySelector('.proxyServerList'))
        });
    }
    return routes;
}
function showProxyMessage(holder, text, kind){
    holder.replaceChildren(makeElement('div', 'text-' + kind, text));
}
function saveProxyRoutes(){
    let result = document.getElementById('proxySaveResult');
    let routes = readProxyRoutes().filter(route => route.hostname !== "");
    let keep = Array.from(document.querySelectorAll('#proxyOthers .proxyKeep')).filter(box => box.checked).map(box => box.value);
    let button = document.getElementById('proxySaveButton');
    button.disabled = true;
    showProxyMessage(result, "Saving...", "secondary");

    fetch('/mcservers/api/?function=proxy_save_routes&id=' + serverId, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({routes: routes, default: readServerList(document.getElementById('proxyDefaultList')), keep: keep})
    })
        .then(response => response.json())
        .then(saved => {
            if(!saved.success){
                showProxyMessage(result, "Not saved: " + saved.error, "danger");
                return;
            }
            showProxyMessage(result, saved.reloaded ? "Saved, the proxy is using the new routes." : "Saved, the proxy uses them when it next starts.", "success");
            for(let restartId of saved.restartNeeded || []){
                let line = makeElement('div', 'mt-1', "Server " + restartId + " now listens " + (proxyOnOtherPc(restartId) ? "on the network for the proxy" : "only for the proxy") + " (server-ip), it needs a restart for that. ");
                line.appendChild(restartButton(restartId));
                result.appendChild(line);
            }
            for(let warning of saved.warnings || []){
                result.appendChild(makeElement('div', 'mt-1 text-warning', warning));
            }
            // Removed servers are no longer "other" servers.
            proxyData.others = proxyData.others.filter(other => keep.includes(other.name));
            renderProxyOthers();
            loadProxyChecks();

            // Offer to add new addresses in the Cloudflare domain to its DNS.
            let hostnames = routes.map(route => route.hostname.toLowerCase());
            let added = hostnames.filter(name => !proxySavedHostnames.includes(name) && cloudflareHostname(name));
            proxySavedHostnames = hostnames;
            if(added.length){
                showDnsPopup(added, true);
            }
        })
        .catch(error => showProxyMessage(result, "Failed to save: " + error, "danger"))
        .finally(() => button.disabled = false);
}
// Whether a server is on another PC than this proxy.
function proxyOnOtherPc(id){
    let server = proxyData.servers.find(server => server.ref === id);
    return !!server && server.node !== proxyData.proxyNode;
}
function pcName(node){
    return node === "" ? "the main PC" : node;
}
function restartButton(restartId){
    let button = makeElement('button', 'btn btn-sm btn-warning', "Restart " + (restartId === serverId ? "the proxy" : restartId) + " now");
    button.onclick = () => restartServer(restartId, button);
    return button;
}
function restartServer(restartId, button){
    button.disabled = true;
    apiAction('/mcservers/api/?function=restart_server&id=' + restartId, error => {
        if(error){
            alert("Couldn't restart: " + error);
            button.disabled = false;
            return;
        }
        button.textContent = "Restarting, players get a 10 second warning";
        let note = document.getElementById('proxyFixNote');
        if(note && note.dataset.server === restartId){
            setTimeout(() => note.remove(), 3000);
        }
        setTimeout(loadProxyChecks, 3000);
    });
}
function loadProxyChecks(){
    let holder = document.getElementById('proxyChecks');
    if(!holder){
        return;
    }
    fetch('/mcservers/api/?function=proxy_checks&id=' + serverId)
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                showProxyMessage(holder, "Couldn't check: " + result.error, "danger");
                return;
            }
            holder.replaceChildren();
            let note = document.getElementById('proxyFixNote');
            let noteServer = note ? result.checks.servers[note.dataset.server] : null;
            if(noteServer && noteServer.checks.some(check => check.fix === "restart" || check.text === "It's running with its current settings")){
                note.remove();
            }
            holder.appendChild(renderCheckGroup("This proxy", result.checks.proxy, null, result.proxyState, null));
            let ids = Object.keys(result.checks.servers);
            for(let id of ids){
                let server = result.checks.servers[id];
                let where = server.node !== undefined && server.node !== proxyData.proxyNode ? ", on " + pcName(server.node) : "";
                holder.appendChild(renderCheckGroup("Server " + id + " - " + server.name + " (" + server.type + ", " + server.state + where + ")", server.checks, id, server.state, server.job));
            }
            if(ids.length === 0){
                holder.appendChild(makeElement('p', 'text-secondary', "No routes use any of your mcservers servers yet."));
            }
        })
        .catch(error => showProxyMessage(holder, "Couldn't check: " + error, "danger"));
}
function renderCheckGroup(title, checks, checkServerId, state, job){
    let group = makeElement('div', 'proxyCheckGroup mb-3');
    group.appendChild(makeElement('h6', 'mb-1', title));
    let list = makeElement('ul', 'list-unstyled mb-0');
    for(let check of checks){
        let item = makeElement('li', 'proxyCheck');
        let mark = check.ok ? "✓" : (check.level === "error" ? "✗" : (check.level === "info" ? "i" : "!"));
        item.appendChild(makeElement('span', 'proxyCheckMark text-' + (check.ok ? "success" : (check.level === "error" ? "danger" : (check.level === "info" ? "info" : "warning"))), mark));
        item.appendChild(makeElement('span', '', check.text));
        if(!check.ok && check.fix){
            if(check.fix === "restart" && job){
                item.appendChild(makeElement('span', 'ms-2 text-secondary', job.kind === "restart" ? "(restart in " + job.secondsLeft + "s)" : "(a backup is waiting)"));
            }
            else if(check.fix === "restart"){
                item.appendChild(document.createTextNode(" "));
                item.appendChild(restartButton(checkServerId));
            }
            else{
                let button = makeElement('button', 'btn btn-sm btn-outline-info ms-2', proxyFixLabels[check.fix] || "Fix it");
                button.onclick = () => runProxyFix(check.fix, checkServerId, button, item);
                item.appendChild(button);
            }
        }
        list.appendChild(item);
    }
    group.appendChild(list);
    return group;
}
function runProxyFix(fix, fixServerId, button, item){
    button.disabled = true;
    button.textContent = "Working...";
    fetch('/mcservers/api/?function=proxy_fix&id=' + serverId + '&fix=' + encodeURIComponent(fix) + '&server=' + encodeURIComponent(fixServerId || ""))
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                button.remove();
                item.appendChild(makeElement('span', 'ms-2 text-danger', result.error));
                return;
            }
            if(result.restart){
                // One note, which the checks remove if they can show the restart themselves.
                document.getElementById('proxyFixNote')?.remove();
                let note = makeElement('div', 'mb-2', "Done. " + (result.restart === serverId ? "The proxy" : "Server " + result.restart) + " needs a restart for it. ");
                note.id = "proxyFixNote";
                note.dataset.server = result.restart;
                note.appendChild(restartButton(result.restart));
                document.getElementById('proxyChecks').before(note);
            }
            loadProxyChecks();
        })
        .catch(error => {
            button.disabled = false;
            button.textContent = proxyFixLabels[fix] || "Fix it";
            alert("Failed: " + error);
        });
}

// Backups page: the automatic backup schedule and the list of backups.
let backupData = null;
const backupDayNames = {mon: "Mon", tue: "Tue", wed: "Wed", thu: "Thu", fri: "Fri", sat: "Sat", sun: "Sun"};

function backupPageInit(data){
    backupData = data;
    renderBackupSettings();
    renderBackupList();
    pollRestore(true);
}
function backupField(labelText, input, help){
    let row = makeElement('div', 'row mb-2 align-items-center');
    let label = makeElement('label', 'col-sm-4 col-form-label', labelText);
    if(input.id){
        label.htmlFor = input.id;
    }
    row.appendChild(label);
    let cell = makeElement('div', 'col-sm-8');
    cell.appendChild(input);
    if(help){
        cell.appendChild(makeElement('div', 'form-text', help));
    }
    row.appendChild(cell);
    return row;
}
function backupNumberInput(id, value, min, max, step){
    let input = makeElement('input', 'form-control form-control-sm backupNumber');
    input.type = "number";
    input.id = id;
    input.min = min;
    input.max = max;
    input.step = step;
    input.value = value;
    input.oninput = describeBackupKeep;
    return input;
}
function backupSwitch(id, checked, text){
    let holder = makeElement('div', 'form-check form-switch');
    let box = makeElement('input', 'form-check-input');
    box.type = "checkbox";
    box.role = "switch";
    box.id = id;
    box.checked = checked;
    let label = makeElement('label', 'form-check-label', text);
    label.htmlFor = id;
    holder.appendChild(box);
    holder.appendChild(label);
    return holder;
}
function renderBackupSettings(){
    let settings = backupData.settings;
    let holder = document.getElementById('backupSettings');
    holder.replaceChildren();

    let enabled = backupSwitch('backupEnabled', settings.enabled, "Back this server up automatically");
    enabled.querySelector('input').onchange = updateBackupEnabled;
    holder.appendChild(enabled);
    holder.appendChild(makeElement('div', 'mb-3 mt-1', ""));
    holder.lastChild.id = "backupNext";

    let schedule = makeElement('div', 'backupSchedule');
    schedule.id = "backupSchedule";

    let time = makeElement('input', 'form-control form-control-sm');
    time.type = "time";
    time.id = "backupTime";
    time.value = settings.time;
    time.style.maxWidth = "140px";
    schedule.appendChild(backupField("Time", time, "In the time zone of the computer running the servers (" + backupData.timeZone + ")."));

    let days = makeElement('div', 'backupDays');
    for(let day of Object.keys(backupDayNames)){
        let check = makeElement('div', 'form-check form-check-inline');
        let box = makeElement('input', 'form-check-input backupDay');
        box.type = "checkbox";
        box.value = day;
        box.id = "backupDay_" + day;
        box.checked = settings.days.includes(day);
        box.onchange = describeBackupKeep;
        let label = makeElement('label', 'form-check-label', backupDayNames[day]);
        label.htmlFor = box.id;
        check.appendChild(box);
        check.appendChild(label);
        days.appendChild(check);
    }
    schedule.appendChild(backupField("Days", days));

    let keep = makeElement('div', 'backupKeep');
    for(let [tier, text] of [["daily", "days"], ["weekly", "weeks"], ["monthly", "months"]]){
        let group = makeElement('div', 'input-group input-group-sm backupKeepGroup');
        group.appendChild(backupNumberInput("backupKeep_" + tier, settings.keep[tier], 0, 1000, 1));
        group.appendChild(makeElement('span', 'input-group-text', text));
        keep.appendChild(group);
    }
    let keepText = makeElement('div', 'form-text');
    keepText.id = "backupKeepText";
    let keepRow = backupField("Keep the newest backup from the last", keep);
    keepRow.querySelector('.col-sm-8').appendChild(keepText);
    schedule.appendChild(keepRow);

    let size = backupNumberInput("backupMaxSize", settings.maxSizeGB, 0, 100000, "any");
    size.style.maxWidth = "140px";
    schedule.appendChild(backupField("Size limit (GB)", size, "The oldest automatic backups are deleted to keep them all under this, the newest is always kept. 0 for no limit."));

    let warn = backupNumberInput("backupWarn", settings.warnPlayersMinutes, 0, 120, "any");
    warn.style.maxWidth = "140px";
    schedule.appendChild(backupField("Warn players (minutes)", warn, "How long before a running server stops for its backup players are told."));

    schedule.appendChild(backupField("", backupSwitch('backupSkipUnused', settings.skipIfUnused, "Skip the backup if the server hasn't been started since its last one")));
    holder.appendChild(schedule);

    // OneDrive works whether or not backups are made automatically, so it isn't part of the schedule.
    if(backupData.oneDrive){
        let oneDrive = makeElement('div', 'mt-3 pt-3 border-top border-secondary');
        oneDrive.appendChild(backupSwitch('backupOnlineOnly', settings.onlineOnly, "Keep only the newest backup on this PC, the others online-only in OneDrive"));
        let hours = backupNumberInput("backupOnlineHours", settings.onlineOnlyAfterHours, 1, 8760, "any");
        hours.style.maxWidth = "140px";
        oneDrive.appendChild(backupField("Once a backup is (hours old)", hours, "Gives OneDrive time to upload a backup before its space on this PC is freed. Backups set to always stay on this PC are left alone."));
        if(backupData.oneDriveBy){
            oneDrive.appendChild(makeElement('div', 'form-text', "This server's backups are in the OneDrive folder on " + backupData.oneDriveBy + " (" + backupData.oneDrive + "), which it reaches over the network, so " + backupData.oneDriveBy + " makes them online-only."));
        }
        holder.appendChild(oneDrive);
    }
    else if(backupData.oneDriveBy){
        // Shared with another PC that looks after OneDrive, which didn't fill in where the backups are.
        holder.appendChild(makeElement('div', 'form-text mt-3', "This server's backups folder (" + backupData.backupsFolder + ") is in the OneDrive folder that " + backupData.oneDriveBy + " looks after. It shows and changes which backups are online-only once it is the main PC with mcservers 1.36.1 or newer and can be reached."));
    }
    else if(backupData.windows){
        holder.appendChild(makeElement('div', 'form-text mt-3', "Backups can be kept online-only in OneDrive when the backups folder (" + backupData.backupsFolder + ") is inside a OneDrive folder."));
    }

    updateBackupEnabled();
}
function updateBackupEnabled(){
    let enabled = document.getElementById('backupEnabled').checked;
    document.getElementById('backupSchedule').classList.toggle('backupDisabled', !enabled);
    for(let input of document.querySelectorAll('#backupSchedule input')){
        input.disabled = !enabled;
    }
    let next = document.getElementById('backupNext');
    if(!enabled){
        next.className = "mb-3 mt-1 text-secondary";
        next.textContent = "Automatic backups are off.";
    }
    else{
        next.className = "mb-3 mt-1";
        next.textContent = backupData.nextText ? "Next automatic backup: " + backupData.nextText : "Save to see when the next automatic backup is.";
    }
    describeBackupKeep();
}
// Says in words what the keep numbers mean.
function describeBackupKeep(){
    let text = document.getElementById('backupKeepText');
    if(!text){
        return;
    }
    let value = id => Math.max(0, parseInt(document.getElementById(id).value) || 0);
    let daily = value('backupKeep_daily'), weekly = value('backupKeep_weekly'), monthly = value('backupKeep_monthly');
    let total = daily + weekly + monthly;
    let days = document.querySelectorAll('.backupDay:checked').length;
    let parts = [];
    if(daily){
        parts.push("the newest backup of each of the last " + daily + (daily === 1 ? " day that has one" : " days that have one"));
    }
    if(weekly){
        parts.push((daily ? "then " : "") + "of " + weekly + " more week" + (weekly === 1 ? "" : "s"));
    }
    if(monthly){
        parts.push((daily || weekly ? "then " : "") + "of " + monthly + " more month" + (monthly === 1 ? "" : "s"));
    }
    if(total === 0){
        text.textContent = "Keep at least one.";
        text.className = "form-text text-danger";
        return;
    }
    text.className = "form-text";
    text.textContent = "Keeps up to " + total + " automatic backup" + (total === 1 ? "" : "s") + ": " + parts.join(", ") + "."
        + (days === 0 ? " Pick at least one day above." : "");
}
function readBackupSettings(){
    let number = id => Number(document.getElementById(id).value);
    // Not parseInt, so 1.5 is refused rather than quietly saved as 1.
    let whole = id => Number(document.getElementById(id).value);
    return {
        enabled: document.getElementById('backupEnabled').checked,
        time: document.getElementById('backupTime').value,
        days: Array.from(document.querySelectorAll('.backupDay:checked')).map(box => box.value),
        keep: {daily: whole('backupKeep_daily'), weekly: whole('backupKeep_weekly'), monthly: whole('backupKeep_monthly')},
        maxSizeGB: number('backupMaxSize'),
        warnPlayersMinutes: number('backupWarn'),
        skipIfUnused: document.getElementById('backupSkipUnused').checked,
        ...backupOnlineSettings()
    };
}
function backupOnlineSettings(){
    let onlineOnly = document.getElementById('backupOnlineOnly');
    return onlineOnly ? {onlineOnly: onlineOnly.checked, onlineOnlyAfterHours: Number(document.getElementById('backupOnlineHours').value)} : {};
}
function saveBackupSettings(){
    let result = document.getElementById('backupSaveResult');
    let button = document.getElementById('backupSaveButton');
    let settings = readBackupSettings();
    if(settings.enabled){
        for(let [key, value] of [["daily", settings.keep.daily], ["weekly", settings.keep.weekly], ["monthly", settings.keep.monthly]]){
            if(!Number.isInteger(value)){
                showProxyMessage(result, "The number of " + key + " backups to keep must be a whole number.", "danger");
                return;
            }
        }
    }
    else{
        // Only turning them off: the other settings stay as they were, apart from OneDrive's, which aren't part of the schedule.
        settings = {enabled: false, ...backupOnlineSettings()};
    }
    button.disabled = true;
    showProxyMessage(result, "Saving...", "secondary");
    result.firstChild.classList.add('d-inline');
    fetch('/mcservers/api/?function=backup_settings_save&id=' + serverId, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(settings)
    })
        .then(response => response.json())
        .then(saved => {
            if(!saved.success){
                showProxyMessage(result, "Not saved: " + saved.error, "danger");
                return;
            }
            if(saved.overview){
                backupData = saved.overview;
                renderBackupSettings();
                renderBackupList();
            }
            showProxyMessage(result, "Saved.", "success");
        })
        .catch(error => showProxyMessage(result, "Failed to save: " + error, "danger"))
        .finally(() => {
            button.disabled = false;
            if(result.firstChild){
                result.firstChild.classList.add('d-inline');
            }
        });
}
function formatBackupSize(bytes){
    if(bytes >= 1024 ** 3){
        return (bytes / 1024 ** 3).toFixed(2) + " GB";
    }
    if(bytes >= 1024 ** 2){
        return (bytes / 1024 ** 2).toFixed(1) + " MB";
    }
    return Math.max(1, Math.round(bytes / 1024)) + " KB";
}
function renderBackupList(){
    let holder = document.getElementById('backupList');
    holder.replaceChildren();
    let backups = backupData.backups;
    if(backups.length === 0){
        holder.appendChild(makeElement('p', 'text-secondary', "This server has no backups yet."));
        return;
    }
    let autoSize = backups.filter(b => b.auto).reduce((sum, b) => sum + b.size, 0);
    let allSize = backups.reduce((sum, b) => sum + b.size, 0);
    holder.appendChild(makeElement('p', 'mb-2', backups.length + " backup" + (backups.length === 1 ? "" : "s") + ", " + formatBackupSize(allSize) + " (automatic ones: " + formatBackupSize(autoSize) + ")."));

    let table = makeElement('table', 'table table-dark table-sm align-middle');
    let head = makeElement('tr');
    let oneDrive = Boolean(backupData.oneDrive);
    for(let title of ["Name", "Made", "Size", "Kind", "", ...(oneDrive ? ["Where"] : []), ""]){
        head.appendChild(makeElement('th', '', title));
    }
    table.appendChild(makeElement('thead')).appendChild(head);
    let body = makeElement('tbody');
    for(let backup of backups){
        let row = makeElement('tr');
        row.appendChild(makeElement('td', 'text-break', backup.name));
        row.appendChild(makeElement('td', 'text-nowrap', backup.date));
        row.appendChild(makeElement('td', 'text-nowrap', formatBackupSize(backup.size)));
        row.appendChild(makeElement('td', '', backup.auto ? "Automatic" : "By hand"));
        let note = makeElement('td', 'small');
        if(backup.auto && !backup.kept){
            note.textContent = "Deleted after the next automatic backup";
            note.classList.add('text-warning');
        }
        else if(!backup.auto){
            note.textContent = "Never deleted automatically";
            note.classList.add('text-secondary');
        }
        row.appendChild(note);
        if(oneDrive){
            row.appendChild(makeElement('td', 'small text-nowrap ' + (backup.storage === "online" ? "text-info" : ""), backupStorageNames[backup.storage] || "?"));
        }
        let buttons = makeElement('td', 'text-end text-nowrap');
        let restore = makeElement('button', 'btn btn-sm btn-outline-light restoreButton', "Restore");
        restore.disabled = restoreRunning;
        restore.onclick = () => askRestore(backup);
        buttons.appendChild(restore);
        if(oneDrive && backup.storage){
            let online = backup.storage === "online";
            let move = makeElement('button', 'btn btn-sm btn-outline-info ms-1 backupStorageButton', online ? "Keep on this PC" : "Make online-only");
            move.title = online ? "Download it from OneDrive and always keep it on this PC" : "OneDrive frees its space on this PC once it has uploaded it";
            move.onclick = () => backupAction("backup_storage", {backup: backup.name, where: online ? "local" : "online"}, move);
            buttons.appendChild(move);
        }
        let remove = makeElement('button', 'btn btn-sm btn-outline-danger ms-1 backupDeleteButton', "Delete");
        remove.onclick = () => {
            // A second click within 4 seconds deletes it.
            if(remove.dataset.armed){
                backupAction("backup_delete", {backup: backup.name}, remove);
                return;
            }
            remove.dataset.armed = "1";
            remove.textContent = "Really delete?";
            remove.classList.replace('btn-outline-danger', 'btn-danger');
            setTimeout(() => {
                if(remove.isConnected && remove.dataset.armed && !remove.disabled){
                    delete remove.dataset.armed;
                    remove.textContent = "Delete";
                    remove.classList.replace('btn-danger', 'btn-outline-danger');
                }
            }, 4000);
        };
        buttons.appendChild(remove);
        row.appendChild(buttons);
        body.appendChild(row);
    }
    table.appendChild(body);
    holder.appendChild(table);
}

// Cloudflare DNS for proxy addresses
let proxySavedHostnames = [];
function cloudflareHostname(hostname){
    let cloudflare = proxyData.cloudflare;
    return Boolean(cloudflare) && hostname.endsWith("." + cloudflare.zone) && hostname !== cloudflare.target;
}
function dnsModal(){
    let modal = document.getElementById('proxyDnsModal');
    if(modal){
        return modal;
    }
    modal = makeElement('div', 'modal fade');
    modal.id = "proxyDnsModal";
    modal.tabIndex = -1;
    let dialog = makeElement('div', 'modal-dialog modal-lg');
    let content = makeElement('div', 'modal-content text-bg-dark border-secondary');
    let header = makeElement('div', 'modal-header');
    header.appendChild(makeElement('h5', 'modal-title', "Add to Cloudflare?"));
    let close = makeElement('button', 'btn-close btn-close-white');
    close.type = "button";
    close.dataset.bsDismiss = "modal";
    header.appendChild(close);
    let body = makeElement('div', 'modal-body');
    body.id = "proxyDnsBody";
    let footer = makeElement('div', 'modal-footer');
    let later = makeElement('button', 'btn btn-outline-secondary', "Not now");
    later.type = "button";
    later.id = "proxyDnsLater";
    later.dataset.bsDismiss = "modal";
    let add = makeElement('button', 'btn btn-primary', "Add to Cloudflare");
    add.type = "button";
    add.id = "proxyDnsAdd";
    footer.appendChild(later);
    footer.appendChild(add);
    content.appendChild(header);
    content.appendChild(body);
    content.appendChild(footer);
    dialog.appendChild(content);
    modal.appendChild(dialog);
    document.body.appendChild(modal);
    return modal;
}
// Checks addresses in Cloudflare and offers to add the missing ones as aliases of the main address (such as mc.example.com).
// After saving (onlyIfNeeded) nothing is shown unless there is something to add.
function showDnsPopup(hostnames, onlyIfNeeded){
    let modalElement = dnsModal();
    let modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    let body = document.getElementById('proxyDnsBody');
    let add = document.getElementById('proxyDnsAdd');
    let later = document.getElementById('proxyDnsLater');
    let cloudflare = proxyData.cloudflare;
    add.hidden = true;
    later.textContent = "Close";
    body.replaceChildren(makeElement('p', 'text-secondary', "Checking Cloudflare..."));
    if(!onlyIfNeeded){
        modal.show();
    }

    fetch('/mcservers/api/?function=proxy_dns_status&id=' + serverId, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({hostnames: hostnames})
    })
        .then(response => response.json())
        .then(data => {
            if(!data.success){
                if(!onlyIfNeeded){
                    body.replaceChildren(makeElement('p', 'text-danger', data.error));
                }
                return;
            }
            let needsSrv = cloudflare.port !== 25565;
            let addable = [];
            body.replaceChildren();
            let intro = makeElement('p', '', "");
            body.appendChild(intro);
            let list = makeElement('div', '');
            body.appendChild(list);

            for(let status of data.statuses){
                let line = makeElement('div', 'mb-2');
                let missingSrv = needsSrv && status.srv && status.srv.length === 0;
                if(!status.success){
                    line.appendChild(makeElement('div', 'text-danger', status.hostname + ": " + status.error));
                }
                else if(!status.inZone){
                    line.appendChild(makeElement('div', 'text-secondary', status.hostname + " isn't part of " + data.zone + "."));
                }
                else if(status.aliasDone && !missingSrv){
                    line.appendChild(makeElement('div', 'text-success', "✓ " + status.hostname + " already points at " + data.target + "."));
                }
                else if(!status.aliasDone && status.records.length){
                    let existing = status.records.map(record => record.type + " → " + record.content).join(", ");
                    line.appendChild(makeElement('div', 'text-warning', status.hostname + " already has DNS records (" + existing + "), so it is left as it is."));
                }
                else if(status.targetRecords.length === 0){
                    line.appendChild(makeElement('div', 'text-danger', data.target + " has no DNS records, so there is nothing to point " + status.hostname + " at."));
                }
                else if(status.targetProxied){
                    line.appendChild(makeElement('div', 'text-danger', data.target + " goes through Cloudflare's proxy (orange cloud), which doesn't pass Minecraft connections. Set it to DNS only to add aliases of it."));
                }
                else{
                    let check = makeElement('div', 'form-check');
                    let box = makeElement('input', 'form-check-input proxyDnsHostname');
                    box.type = "checkbox";
                    box.checked = true;
                    box.value = status.hostname;
                    box.id = "proxyDns_" + status.hostname.replace(/[^a-z0-9]/g, "_");
                    let parts = [];
                    if(!status.aliasDone){
                        parts.push("a CNAME record pointing it at " + data.target);
                    }
                    if(missingSrv){
                        parts.push("an SRV record for port " + cloudflare.port);
                    }
                    let label = makeElement('label', 'form-check-label', "");
                    label.htmlFor = box.id;
                    label.appendChild(makeElement('strong', '', status.hostname));
                    label.appendChild(document.createTextNode(": " + parts.join(" and ")));
                    check.appendChild(box);
                    check.appendChild(label);
                    line.appendChild(check);
                    addable.push(status.hostname);
                }
                list.appendChild(line);
            }

            if(addable.length){
                intro.textContent = (addable.length === 1 ? "This address isn't" : "These addresses aren't") + " in " + data.zone + "'s DNS yet. Players can only use " + (addable.length === 1 ? "it" : "them") + " once " + (addable.length === 1 ? "it is" : "they are") + ":";
                body.appendChild(makeElement('p', 'text-secondary small mt-3 mb-0', "The records are DNS only (grey cloud), as Cloudflare's proxy doesn't pass Minecraft connections. They usually work within a few minutes."));
                add.hidden = false;
                add.disabled = false;
                later.textContent = "Not now";
                add.onclick = () => addDnsRecords(add, later);
                modal.show();
            }
            else if(!onlyIfNeeded){
                intro.textContent = "Nothing to add.";
            }
        })
        .catch(error => {
            if(!onlyIfNeeded){
                body.replaceChildren(makeElement('p', 'text-danger', "Failed to check Cloudflare: " + error));
            }
        });
}
async function addDnsRecords(add, later){
    let boxes = Array.from(document.querySelectorAll('.proxyDnsHostname')).filter(box => box.checked);
    if(boxes.length === 0){
        return;
    }
    add.disabled = true;
    later.disabled = true;
    for(let box of boxes){
        box.disabled = true;
        let line = box.closest('.mb-2');
        let result = makeElement('div', 'small text-secondary ms-4', "Adding...");
        line.appendChild(result);
        try{
            let response = await fetch('/mcservers/api/?function=proxy_dns_add&id=' + serverId, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({hostname: box.value})
            });
            let added = await response.json();
            if(added.success){
                result.className = "small text-success ms-4";
                result.textContent = added.created.length ? "Added: " + added.created.join(", ") : "Nothing needed adding.";
            }
            else{
                result.className = "small text-danger ms-4";
                result.textContent = added.error + (added.created && added.created.length ? " (added: " + added.created.join(", ") + ")" : "");
            }
        }
        catch(error){
            result.className = "small text-danger ms-4";
            result.textContent = "Failed: " + error;
        }
    }
    add.hidden = true;
    later.disabled = false;
    later.textContent = "Close";
}

// Settings page: the main settings of a server.
let settingsData = null;
const settingsGroupNames = {general: "General", world: "World", players: "Players"};

function settingsPageInit(data){
    settingsData = data;
    let missing = document.getElementById('settingsMissing');
    if(data.missing){
        missing.appendChild(makeElement('div', 'alert alert-secondary py-2', data.missing));
    }
    let holder = document.getElementById('settingsGroups');
    for(let [group, title] of Object.entries(settingsGroupNames)){
        let settings = data.settings.filter(setting => setting.group === group);
        if(settings.length === 0){
            continue;
        }
        let card = makeElement('div', 'mcsCard');
        card.appendChild(makeElement('h6', 'mb-3', title));
        for(let setting of settings){
            card.appendChild(settingRow(setting));
        }
        holder.appendChild(card);
    }
}
function settingRow(setting){
    let row = makeElement('div', 'row mb-2 align-items-center settingRow');
    let id = "setting_" + setting.key;
    let label = makeElement('label', 'col-sm-4 col-form-label', setting.label);
    label.htmlFor = id;
    row.appendChild(label);
    let cell = makeElement('div', 'col-sm-8');
    let input;
    if(setting.type === "boolean"){
        let holder = makeElement('div', 'form-check form-switch mb-0');
        input = makeElement('input', 'form-check-input');
        input.type = "checkbox";
        input.role = "switch";
        input.checked = setting.value === true;
        holder.appendChild(input);
        cell.appendChild(holder);
    }
    else if(setting.type === "select"){
        input = makeElement('select', 'form-select form-select-sm settingInput');
        for(let [value, text] of setting.options){
            let option = makeElement('option', '', text);
            option.value = value;
            option.selected = value === setting.value;
            input.appendChild(option);
        }
        cell.appendChild(input);
    }
    else{
        input = makeElement('input', 'form-control form-control-sm settingInput');
        input.type = setting.type === "integer" ? "number" : "text";
        if(setting.type === "integer"){
            if(setting.min !== null){ input.min = setting.min; }
            if(setting.max !== null){ input.max = setting.max; }
            input.step = 1;
        }
        if(setting.maxLength){
            input.maxLength = setting.maxLength;
        }
        input.value = setting.value === null ? "" : setting.value;
        if(setting.key === "worldName" && settingsData.worlds.length){
            let list = makeElement('datalist');
            list.id = "settingWorlds";
            for(let world of settingsData.worlds){
                let option = makeElement('option');
                option.value = world;
                list.appendChild(option);
            }
            cell.appendChild(list);
            input.setAttribute('list', "settingWorlds");
        }
        if(setting.unit){
            let group = makeElement('div', 'input-group input-group-sm settingInputGroup');
            group.appendChild(input);
            group.appendChild(makeElement('span', 'input-group-text', setting.unit));
            cell.appendChild(group);
        }
        else{
            cell.appendChild(input);
        }
    }
    input.id = id;
    input.dataset.key = setting.key;
    input.classList.add('settingField');
    let markChanged = () => input.classList.toggle('settingChanged', settingValue(input, setting) !== setting.value);
    input.addEventListener('input', markChanged);
    input.addEventListener('change', markChanged);

    let help = setting.desc;
    if(setting.key === "worldName" && settingsData.worlds.length){
        help += " This server has: " + settingsData.worlds.join(", ") + ".";
    }
    if(help){
        cell.appendChild(makeElement('div', 'form-text', help));
    }
    row.appendChild(cell);
    return row;
}
function settingValue(input, setting){
    if(setting.type === "boolean"){
        return input.checked;
    }
    if(setting.type === "integer"){
        let text = input.value.trim();
        return /^-?\d+$/.test(text) ? parseInt(text) : text;
    }
    return input.value;
}
function saveSettings(){
    let result = document.getElementById('settingsSaveResult');
    let button = document.getElementById('settingsSaveButton');
    let changes = {};
    for(let setting of settingsData.settings){
        let input = document.getElementById("setting_" + setting.key);
        let value = settingValue(input, setting);
        if(value !== setting.value){
            changes[setting.key] = value;
        }
    }
    if(Object.keys(changes).length === 0){
        showProxyMessage(result, "Nothing has changed.", "secondary");
        result.firstChild.classList.add('d-inline');
        return;
    }
    button.disabled = true;
    showProxyMessage(result, "Saving...", "secondary");
    result.firstChild.classList.add('d-inline');
    fetch('/mcservers/api/?function=settings_save&id=' + serverId, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({changes: changes})
    })
        .then(response => response.json())
        .then(saved => {
            result.replaceChildren();
            if(!saved.success){
                result.appendChild(makeElement('span', 'text-danger', "Not saved: " + saved.error));
                return;
            }
            for(let setting of settingsData.settings){
                if(setting.key in changes){
                    setting.value = changes[setting.key];
                    document.getElementById("setting_" + setting.key).classList.remove('settingChanged');
                }
            }
            if('name' in changes){
                let name = document.getElementById('sidebarServerName');
                if(name){
                    name.textContent = changes.name;
                }
            }
            if('maxMem' in changes){
                serverInfo['run']['maxMem'] = changes.maxMem;
            }
            let text = "Saved.";
            if(saved.reloaded){
                text += " The proxy has reloaded its settings.";
            }
            if(saved.proxies && saved.proxies.length){
                text += " Proxy " + saved.proxies.join(", ") + " now sends players to the new port.";
            }
            result.appendChild(makeElement('span', 'text-success', text));
            if(saved.restartNeeded){
                result.appendChild(makeElement('span', 'text-secondary ms-2', "The server uses the changes after it restarts."));
                let restart = makeElement('button', 'btn btn-sm btn-warning ms-2', "Restart now");
                restart.onclick = () => {
                    restart.disabled = true;
                    apiAction('/mcservers/api/?function=restart_server&id=' + serverId, error => {
                        restart.textContent = error ? "Couldn't restart: " + error : "Restarting, players get a 10 second warning";
                        restart.disabled = !error;
                    });
                };
                result.appendChild(restart);
            }
        })
        .catch(error => {
            result.replaceChildren(makeElement('span', 'text-danger', "Failed to save: " + error));
        })
        .finally(() => button.disabled = false);
}

// Moving the server to another PC, on the Actions page.
let moveData = null;
const moveStateTexts = {
    starting: "Getting ready",
    listing: "Listing its files",
    finishing: "Putting it in place",
    cleaning: "Deleting it from where it was",
    moved: "Giving its proxies its new address",
    failing: "Something went wrong, putting it back"
};
function moveInit(data){
    moveData = data;
    if(data.job){
        showMove(data.job);
        if(!data.job.done){
            setTimeout(pollMove, 1000);
        }
    }
}
function bytesText(bytes){
    return bytes >= 1073741824 ? (bytes / 1073741824).toFixed(1) + " GB" : Math.round(bytes / 1048576) + " MB";
}
function moveServerAsk(){
    let select = document.getElementById('moveTo');
    let box = document.getElementById('moveConfirm');
    if(!select.value && select.selectedIndex < 0){
        return;
    }
    let label = select.options[select.selectedIndex].textContent;
    box.replaceChildren();
    box.appendChild(makeElement('div', 'mb-2', "Move server " + serverId + " to " + label + "? Once it is there it is deleted from " + moveData.hereLabel + ". " + (moveData.backups ? "Its " + moveData.backups + " backup" + (moveData.backups === 1 ? " stays" : "s stay") + " on " + moveData.hereLabel + ". " : "") + "It can't be started until it has moved."));
    let go = makeElement('button', 'btn btn-sm btn-warning me-2', "Move it");
    go.onclick = moveServerStart;
    let cancel = makeElement('button', 'btn btn-sm btn-outline-secondary', "Cancel");
    cancel.onclick = () => box.hidden = true;
    box.appendChild(go);
    box.appendChild(cancel);
    box.hidden = false;
}
function moveServerStart(){
    let to = document.getElementById('moveTo').value;
    document.getElementById('moveConfirm').hidden = true;
    document.getElementById('moveButton').disabled = true;
    fetch('/mcservers/api/?function=move_server&id=' + serverId + '&to=' + encodeURIComponent(to))
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                showMoveMessage(result.error, "danger");
                document.getElementById('moveButton').disabled = false;
                return;
            }
            setTimeout(pollMove, 500);
        })
        .catch(error => {
            showMoveMessage("Couldn't start the move: " + error, "danger");
            document.getElementById('moveButton').disabled = false;
        });
}
function showMoveMessage(text, kind){
    let holder = document.getElementById('moveProgress');
    holder.replaceChildren(makeElement('div', 'text-' + kind, text));
    holder.hidden = false;
}
function pollMove(){
    if(!document.getElementById('moveProgress')){
        return; // another page
    }
    fetch('/mcservers/api/?function=move_status&id=' + serverId)
        .then(response => response.json())
        .then(result => {
            let job = result.success ? result.moves[0] : null;
            if(!job){
                setTimeout(pollMove, 2000);
                return;
            }
            showMove(job);
            if(!job.done){
                setTimeout(pollMove, 1000);
            }
            else if(job.state === "done"){
                // The page shows which PC the server is on, so it is loaded again.
                setTimeout(() => window.location.href = "/mcservers/manager/?setPage=actions&id=" + serverId, 2500);
            }
        })
        .catch(() => setTimeout(pollMove, 3000));
}
function showMove(job){
    let holder = document.getElementById('moveProgress');
    holder.replaceChildren();
    holder.hidden = false;
    let button = document.getElementById('moveButton');
    if(button && !job.done){
        button.disabled = true;
    }
    let text;
    if(job.state === "copying"){
        text = "Copying to " + job.toLabel + ": " + bytesText(job.doneBytes) + " of " + bytesText(job.totalBytes) + " (" + job.files + " files)";
    }
    else if(job.state === "done"){
        text = "Moved from " + job.fromLabel + " to " + job.toLabel + ".";
    }
    else if(job.state === "failed"){
        text = "Not moved to " + job.toLabel + ": " + job.error;
    }
    else{
        text = moveStateTexts[job.state] || job.state;
    }
    holder.appendChild(makeElement('div', 'mb-2 ' + (job.state === "failed" ? "text-danger" : (job.state === "done" ? "text-success" : "")), text));
    if(!job.done){
        let bar = makeElement('div', 'progress');
        bar.setAttribute('role', 'progressbar');
        let fill = makeElement('div', 'progress-bar progress-bar-striped progress-bar-animated');
        fill.style.width = job.percent + "%";
        bar.appendChild(fill);
        holder.appendChild(bar);
    }
    for(let warning of job.warnings || []){
        holder.appendChild(makeElement('div', 'mt-1 small text-warning', warning));
    }
}

// Deleting backups, and where they are in OneDrive.
const backupStorageNames = {local: "On this PC", online: "Online only", pinned: "Always on this PC"};
function backupAction(apiFunction, data, button){
    button.disabled = true;
    button.textContent = "Working...";
    fetch('/mcservers/api/?function=' + apiFunction + '&id=' + serverId, {method: "POST", body: JSON.stringify(data)})
        .then(response => response.json())
        .then(result => {
            if(result.overview){
                backupData = result.overview;
                renderBackupList();
            }
            if(!result.success){
                showRestoreText(result.error, "danger");
            }
            else if(apiFunction === "backup_delete"){
                showRestoreText("Deleted backup " + data.backup + ".", "success");
            }
        })
        .catch(error => showRestoreText("Failed: " + error, "danger"));
}

// Restoring a backup, on the Backups page.
let restoreRunning = false;
function restorePhaseText(job){
    let name = job['name'];
    switch(job['phase']){
        case "waiting": return "Restoring backup " + name + " in " + job['secondsLeft'] + "s";
        case "queued": return job['waitingForAnotherBackup'] ? "Restoring backup " + name + " is waiting for another server's backup to finish" : "Restoring backup " + name + " is starting";
        case "stopping": return "Stopping the server to restore backup " + name;
        case "backup": return "Backing up the server as it is now (" + job['beforeName'] + "), before restoring " + name;
        case "restoring": return "Extracting backup " + name;
        case "cleaning": return "Restored backup " + name + ", deleting the replaced files";
        default: return "Restoring backup " + name;
    }
}
function askRestore(backup){
    let holder = document.getElementById('restoreStatus');
    holder.replaceChildren();
    holder.hidden = false;
    let box = makeElement('div', 'alert alert-warning mb-0');
    box.appendChild(makeElement('div', 'mb-2', "Restore " + backup.name + " (made " + backup.date + ")? The server's files are replaced with the backup's. If it is running, players are warned, it is stopped for the restore and started again afterwards."
        + (backup.storage === "online" ? " It is online-only, so OneDrive downloads it first, which can take a while." : "")));
    let first = backupSwitch('restoreBackupFirst', true, "Back up the server as it is now first, as a backup by hand");
    let keep = backupSwitch('restoreKeepBackup', true, "Keep " + backup.name + " afterwards");
    box.appendChild(first);
    box.appendChild(keep);
    let go = makeElement('button', 'btn btn-sm btn-warning me-2 mt-2', "Restore");
    go.onclick = () => startRestore(backup.name);
    let cancel = makeElement('button', 'btn btn-sm btn-outline-secondary mt-2', "Cancel");
    cancel.onclick = () => holder.hidden = true;
    box.appendChild(go);
    box.appendChild(cancel);
    holder.appendChild(box);
    holder.scrollIntoView({block: "nearest"});
}
function startRestore(name){
    let backupFirst = document.getElementById('restoreBackupFirst').checked;
    let keepBackup = document.getElementById('restoreKeepBackup').checked;
    showRestoreText("Starting...", "");
    fetch('/mcservers/api/?function=restore_backup&id=' + serverId, {method: "POST", body: JSON.stringify({backup: name, backupFirst: backupFirst, keepBackup: keepBackup})})
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                showRestoreText(result.error, "danger");
                return;
            }
            setRestoreRunning(true);
            setTimeout(pollRestore, 500);
        })
        .catch(error => showRestoreText("Couldn't start the restore: " + error, "danger"));
}
function showRestoreText(text, kind, extra){
    let holder = document.getElementById('restoreStatus');
    if(!holder){
        return;
    }
    holder.replaceChildren(makeElement('div', kind ? 'text-' + kind : '', text));
    for(let line of extra || []){
        holder.appendChild(makeElement('div', 'small text-warning mt-1', line));
    }
    holder.hidden = false;
}
function setRestoreRunning(running){
    restoreRunning = running;
    for(let button of document.querySelectorAll('.restoreButton')){
        button.disabled = running;
    }
}
// Shows how a restore is going until it has finished. On opening the page, only if one is going on.
function pollRestore(opening){
    if(!document.getElementById('restoreStatus')){
        return; // another page
    }
    fetch('/mcservers/api/?function=backup_status&overview=1&id=' + serverId)
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                if(!opening){
                    setTimeout(pollRestore, 3000);
                }
                return;
            }
            let job = result.job;
            if(job && job.kind === "restore"){
                setRestoreRunning(true);
                showRestoreText(restorePhaseText(job), "");
                setTimeout(pollRestore, 1500);
                return;
            }
            if(opening && !restoreRunning){
                return;
            }
            setRestoreRunning(false);
            let last = result.lastResult;
            if(last && last.kind === "restore"){
                if(last.success){
                    showRestoreText("Restored backup " + last.name + "." + (last.beforeName ? " The server as it was is backup " + last.beforeName + "." : ""), "success", last.warnings);
                }
                else{
                    showRestoreText("Backup " + last.name + " wasn't restored: " + last.error, "danger", last.warnings);
                }
            }
            if(result.overview){
                backupData = result.overview;
                renderBackupList();
            }
        })
        .catch(() => setTimeout(pollRestore, 3000));
}

// Updating the server, on the Update page. Forge and NeoForge, and any update with a backup first, are done by the server manager
// in the background (stopping the server for it if it is running), others are updated straight away.
let updateRunning = false;
let updatePollTimer = null;
function updatePhaseText(job){
    let name = job['name'];
    switch(job['phase']){
        case "waiting": return "Updating to " + name + " in " + job['secondsLeft'] + "s";
        case "queued": return job['waitingForAnotherBackup'] ? "Updating to " + name + " is waiting for another server's backup to finish" : "Updating to " + name + " is starting";
        case "stopping": return "Stopping the server to update it to " + name;
        case "backup": return "Backing up the server as it is now (" + job['beforeName'] + "), before updating to " + name;
        case "updating": return "Installing " + name + ", this can take a few minutes";
        default: return "Updating to " + name;
    }
}
function startUpdate(inBackground){
    let version = document.getElementById('versions').value;
    let build = document.getElementById('specialversions').value;
    let backupFirst = document.getElementById('updateBackupFirst').checked;
    if(version === ""){
        showUpdateText("Pick a version to update to", "danger");
        return;
    }
    if(!inBackground && !backupFirst){
        // Only a jar to download, which takes a few seconds.
        if(build === "" && document.getElementById('specialversions').options.length > 0){
            showUpdateText("Pick a build to update to", "danger");
            return;
        }
        setUpdateRunning(true);
        showUpdateText("Updating...", "");
        ajax('/mcservers/api/?function=updateServer&id=' + serverId + '&version=' + encodeURIComponent(version) + '&specialversion=' + encodeURIComponent(build), 'content');
        return;
    }
    setUpdateRunning(true);
    showUpdateText("Starting...", "");
    fetch('/mcservers/api/?function=update_queue&id=' + serverId, {method: "POST", body: JSON.stringify({version: version, specialVersion: build, backupFirst: backupFirst})})
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                setUpdateRunning(false);
                showUpdateText(result.error, "danger");
                return;
            }
            setTimeout(pollUpdate, 500);
        })
        .catch(error => {
            setUpdateRunning(false);
            showUpdateText("Couldn't start the update: " + error, "danger");
        });
}
function showUpdateText(text, kind, extra){
    let holder = document.getElementById('updateStatus');
    if(!holder){
        return;
    }
    holder.replaceChildren(makeElement('div', kind ? 'text-' + kind : '', text));
    for(let line of extra || []){
        holder.appendChild(makeElement('div', 'small text-warning mt-1', line));
    }
    holder.hidden = false;
}
function setUpdateRunning(running){
    updateRunning = running;
    let button = document.getElementById('updateButton');
    if(button){
        button.disabled = running;
        button.textContent = running ? "Updating..." : "Update";
    }
}
// Shows how an update is going until it has finished, then opens the page again to show the server's new version.
// On opening the page, it shows one that is going on, or how the last one went if it finished in the last 10 minutes.
function pollUpdate(opening){
    if(!document.getElementById('updateStatus')){
        return; // another page
    }
    fetch('/mcservers/api/?function=backup_status&id=' + serverId)
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                if(!opening){
                    setTimeout(pollUpdate, 3000);
                }
                return;
            }
            let job = result.job;
            if(job && job.kind === "update"){
                setUpdateRunning(true);
                showUpdateText(updatePhaseText(job), "");
                setTimeout(pollUpdate, 1500);
                return;
            }
            if(job && opening){
                // A backup, restart or restore: the update button works again once it has finished, or one that hasn't started can be cancelled.
                setUpdateRunning(true);
                let what = job.kind === "backup" ? (job.auto ? "An automatic backup" : "A backup") : (job.kind === "restart" ? "A restart" : "A restore");
                let when = job.phase === "waiting" ? " is waiting to start, in " + (job.secondsLeft >= 60 ? Math.floor(job.secondsLeft / 60) + "m " : "") + (job.secondsLeft % 60) + "s"
                    : (job.phase === "queued" ? " is about to start" : " is in progress");
                showUpdateText(what + when + ". The server can be updated once it has finished.", "warning");
                if(job.phase === "waiting" || job.phase === "queued"){
                    let cancel = makeElement('button', 'btn btn-sm btn-outline-secondary mt-2', "Cancel the " + job.kind);
                    cancel.onclick = () => {
                        cancel.disabled = true;
                        apiAction('/mcservers/api/?function=cancel_backup&id=' + serverId, error => {
                            if(error){
                                cancel.disabled = false;
                                showUpdateText(error, "danger");
                                return;
                            }
                            clearTimeout(updatePollTimer);
                            pollUpdate(true);
                        });
                    };
                    document.getElementById('updateStatus').appendChild(cancel);
                }
                clearTimeout(updatePollTimer);
                updatePollTimer = setTimeout(() => pollUpdate(true), 3000);
                return;
            }
            setUpdateRunning(false);
            let last = result.lastResult;
            if(!opening && last && last.kind === "update" && last.success){
                // The page again, to show the new version (and the versions newer than it).
                window.location.href = "/mcservers/manager/?setPage=update&id=" + serverId;
                return;
            }
            if(last && last.kind === "update" && (!opening || Date.now() / 1000 - last.time < 600)){
                if(last.success){
                    showUpdateText("Updated to " + last.name + "." + (last.beforeName ? " The server as it was is backup " + last.beforeName + "." : ""), "success", last.warnings);
                }
                else{
                    showUpdateText("The server wasn't updated to " + last.name + ": " + last.error, "danger", last.warnings);
                }
            }
            else if(opening){
                document.getElementById('updateStatus').hidden = true;
            }
        })
        .catch(() => setTimeout(pollUpdate, 3000));
}

// The Mods, Plugins and Datapacks pages: checking Modrinth for newer versions, updating, and linking files added by hand to their
// Modrinth project (mcservers 1.40.0).
let contentType = "mod";
let contentLast = null;
let contentAfterReload = null; // How an update went, shown once the page has been opened again.
let contentDeleted = null; // A file deleted before any check, said once the page has been opened again.
function contentInit(type){
    contentType = type;
    contentLast = null;
    if(contentDeleted){
        contentShowStatus("Deleted " + contentDeleted + ".", "success");
        contentDeleted = null;
    }
    if(contentAfterReload){
        let message = contentAfterReload;
        contentAfterReload = null;
        contentCheck(() => contentShowStatus(message.text, message.kind));
    }
}
function contentRow(file){
    return [...document.querySelectorAll('#contentTable tr[data-file]')].find(row => row.dataset.file === file) || null;
}
function contentShowStatus(text, kind){
    let status = document.getElementById('contentStatus');
    if(!status){
        return;
    }
    status.className = 'mb-2 small ' + (kind ? 'text-' + kind : 'text-secondary');
    status.textContent = text;
    status.hidden = text === "";
}
function contentPost(action, body){
    return fetch('/mcservers/api/?function=' + action + '&id=' + serverId, {method: 'POST', body: JSON.stringify(Object.assign({type: contentType}, body))})
        .then(response => response.json());
}
function contentCheck(done){
    let button = document.getElementById('contentCheckButton');
    if(!button){
        return;
    }
    button.disabled = true;
    contentShowStatus("Checking Modrinth...", "");
    fetch('/mcservers/api/?function=content_updates&id=' + serverId + '&type=' + encodeURIComponent(contentType))
        .then(response => response.json())
        .then(result => {
            button.disabled = false;
            if(!result.success){
                contentShowStatus(result.error || "The check didn't work", "danger");
                return;
            }
            contentLast = result;
            contentShowChecked(result);
            if(done){
                done();
            }
        })
        .catch(error => {
            button.disabled = false;
            contentShowStatus("Failed to contact the website: " + error, "danger");
        });
}
function contentShowChecked(result){
    let running = result.state !== "stopped";
    let updates = [];
    let unstable = 0;
    for(let [file, entry] of Object.entries(result.files)){
        let row = contentRow(file);
        if(!row){
            continue;
        }
        let from = row.querySelector('.contentFrom');
        let version = row.querySelector('.contentVersion');
        let action = row.querySelector('.contentAction');
        from.replaceChildren();
        version.replaceChildren();
        action.replaceChildren();
        if(!entry.projectId){
            from.appendChild(makeElement('span', 'text-secondary', "Not found on Modrinth"));
            let link = makeElement('button', 'btn btn-sm btn-outline-light', "Link to Modrinth");
            link.onclick = () => contentOpenLink(file);
            action.appendChild(link);
            continue;
        }
        let page = document.createElement('a');
        page.className = 'link-light';
        page.target = '_blank';
        page.rel = 'noopener';
        page.href = 'https://modrinth.com/project/' + encodeURIComponent(entry.projectId);
        page.textContent = (entry.title || "Modrinth") + " ";
        page.appendChild(makeElement('i', 'bi bi-box-arrow-up-right small', ""));
        from.appendChild(page);
        if(entry.linkedBy === "file"){
            from.appendChild(makeElement('div', 'small text-secondary', "Found by its file"));
        }
        else if(entry.linkedBy === "search"){
            // Linked by hand can be wrong, so it can be undone. A file found by its hash is that project.
            from.appendChild(makeElement('div', 'small text-secondary', "Linked by hand · "));
            let unlink = makeElement('button', 'btn btn-link btn-sm p-0 align-baseline link-secondary small', "Unlink");
            unlink.onclick = () => contentUnlink(file, unlink);
            from.lastChild.append(unlink);
        }
        let installed = entry.installed && entry.installed.number ? entry.installed.number : (entry.installed ? "" : "Version not known");
        if(entry.update && entry.latest){
            version.textContent = (installed ? installed + " → " : "") + entry.latest.number + (entry.latest.type !== "release" ? " (" + entry.latest.type + ")" : "");
            version.className = 'contentVersion small text-warning';
            let update = makeElement('button', 'btn btn-sm btn-success', "Update");
            update.disabled = running;
            update.title = running ? "Stop the server to update" : "";
            update.onclick = () => contentUpdate([file]);
            action.appendChild(update);
            updates.push(file);
        }
        else if(entry.latest){
            version.textContent = installed + (entry.newer ? " · newest " + (entry.installed && entry.installed.type !== "release" ? entry.installed.type + " or release" : "release") : " · up to date");
            version.className = 'contentVersion small text-secondary';
        }
        else{
            version.textContent = (installed ? installed + " · " : "") + (entry.newer ? "no " + (entry.installed && entry.installed.type === "beta" ? "beta or release" : "release") + " for this server" : "no version for this server on Modrinth");
            version.className = 'contentVersion small text-secondary';
        }
        if(entry.newer){
            // Less stable than what is installed, so only updated to when asked, not by Update all.
            version.appendChild(makeElement('div', 'small text-info', "Newer " + entry.newer.type + ": " + entry.newer.number));
            let newer = makeElement('button', 'btn btn-sm btn-outline-info ms-1', "Update to " + entry.newer.type);
            newer.disabled = running;
            newer.title = running ? "Stop the server to update" : "Updates to " + entry.newer.number + ", which is less stable than what is installed. It is then updated to " + entry.newer.type + " versions too.";
            newer.onclick = () => contentUpdate([file], true);
            action.appendChild(newer);
            unstable++;
        }
    }
    let all = document.getElementById('contentUpdateAll');
    all.hidden = updates.length === 0;
    all.disabled = running;
    all.textContent = "Update all (" + updates.length + ")";
    all.dataset.files = JSON.stringify(updates);
    let notLinked = Object.values(result.files).filter(entry => !entry.projectId).length;
    contentShowStatus((updates.length === 0 ? "Everything on Modrinth is up to date." : updates.length + (updates.length === 1 ? " update." : " updates.") + (running ? " Stop the server to update." : ""))
        + (unstable > 0 ? " " + unstable + " " + (unstable === 1 ? "has a newer beta or alpha" : "have newer betas or alphas") + ", which Update all doesn't install." : "")
        + (notLinked > 0 ? " " + notLinked + " " + (notLinked === 1 ? "file isn't" : "files aren't") + " linked to Modrinth." : ""), updates.length > 0 && running ? "warning" : "");
}
function contentUpdateAll(){
    let all = document.getElementById('contentUpdateAll');
    contentUpdate(JSON.parse(all.dataset.files || "[]"));
}
function contentUpdate(files, newer=false){
    if(files.length === 0){
        return;
    }
    document.querySelectorAll('#contentTable .contentAction button, #contentTable .contentDelete button, #contentUpdateAll, #contentCheckButton').forEach(button => button.disabled = true);
    contentShowStatus("Updating " + (files.length === 1 ? files[0] : files.length + " files") + "...", "");
    contentPost('content_update', newer ? {files: files, newer: true} : {files: files})
        .then(result => {
            let lines = [];
            for(let [file, done] of Object.entries(result.results || {})){
                lines.push(done.success ? file + " → " + done.file + (done.added.length ? " (added " + done.added.join(", ") + ")" : "") : file + ": " + done.error);
            }
            // The page again, as file names change, then the check again (see contentInit()).
            contentAfterReload = {text: result.success ? "Updated: " + lines.join(", ") : (result.error || "It didn't work") + (lines.length ? ": " + lines.join(", ") : ""), kind: result.success ? "success" : "danger"};
            setContentPage(contentType === "mod" ? "mods" : contentType + "s");
        })
        .catch(error => contentShowStatus("Failed to contact the website: " + error, "danger"));
}
function contentDelete(button){
    let file = button.closest('tr').dataset.file;
    if(!confirm("Delete " + file + "?\n\nIt can only be got back from a backup.")){
        return;
    }
    button.disabled = true;
    contentShowStatus("Deleting " + file + "...", "");
    contentPost('content_delete', {file: file})
        .then(result => {
            if(!result.success){
                button.disabled = false;
                contentShowStatus(result.error || "It couldn't be deleted", "danger");
                return;
            }
            // The page again for the count, then the check again if there was one (see contentInit()).
            contentAfterReload = contentLast ? {text: "Deleted " + file + ".", kind: "success"} : null;
            contentDeleted = contentLast ? null : file;
            setContentPage(contentType === "mod" ? "mods" : contentType + "s");
        })
        .catch(error => {
            button.disabled = false;
            contentShowStatus("Failed to contact the website: " + error, "danger");
        });
}
function contentUnlink(file, button){
    button.disabled = true;
    contentPost('content_unlink', {file: file}).then(() => contentCheck());
}
// Linking a file added by hand: a search of Modrinth, starting with the start of its file name.
function contentOpenLink(file){
    let panel = document.getElementById('contentLinkPanel');
    panel.replaceChildren();
    panel.hidden = false;
    let title = makeElement('div', 'd-flex align-items-center gap-2 mb-2', "");
    title.appendChild(makeElement('h6', 'mb-0 text-break', "Link " + file + " to Modrinth"));
    let close = makeElement('button', 'btn btn-sm btn-outline-secondary ms-auto', "Cancel");
    close.onclick = () => { panel.hidden = true; panel.replaceChildren(); };
    title.appendChild(close);
    let group = makeElement('div', 'input-group input-group-sm mb-2', "");
    let input = document.createElement('input');
    input.className = 'form-control';
    input.id = 'contentLinkQuery';
    input.value = file.replace(/\.(jar|zip)$/i, "").split("-")[0];
    let search = makeElement('button', 'btn btn-outline-light', "Search");
    group.append(input, search);
    let results = makeElement('div', '', "");
    results.id = 'contentLinkResults';
    panel.append(title, makeElement('div', 'small text-secondary mb-2', "Pick the project this file is from. It is updated from that project from then on."), group, results);
    search.onclick = () => contentLinkSearch(file);
    input.onkeydown = event => { if(event.key === "Enter"){ contentLinkSearch(file); } };
    panel.scrollIntoView({block: "nearest"});
    contentLinkSearch(file);
}
function contentLinkSearch(file){
    let results = document.getElementById('contentLinkResults');
    results.replaceChildren(makeElement('div', 'small text-secondary', "Searching..."));
    fetch('/mcservers/api/?function=content_link_search&id=' + serverId + '&type=' + encodeURIComponent(contentType) + '&query=' + encodeURIComponent(document.getElementById('contentLinkQuery').value))
        .then(response => response.json())
        .then(result => {
            results.replaceChildren();
            if(!result.success || result.results.length === 0){
                results.appendChild(makeElement('div', 'small text-secondary', result.success ? "Nothing was found, try another search." : result.error));
                return;
            }
            for(let project of result.results){
                let row = makeElement('div', 'modrinthResult', "");
                if(project.icon_url){
                    let icon = document.createElement('img');
                    icon.className = 'modrinthIcon';
                    icon.src = project.icon_url;
                    icon.alt = "";
                    row.appendChild(icon);
                }
                let text = makeElement('div', 'modrinthText', "");
                text.appendChild(makeElement('div', 'modrinthTitle text-truncate', project.title));
                text.appendChild(makeElement('div', 'modrinthDescription', project.description || ""));
                text.appendChild(makeElement('div', 'modrinthStats', "by " + project.author + " · " + Number(project.downloads).toLocaleString() + " downloads"));
                let pick = makeElement('button', 'btn btn-sm btn-success modrinthAdd', "This one");
                pick.onclick = () => {
                    pick.disabled = true;
                    pick.textContent = "Linking...";
                    contentPost('content_link', {file: file, projectId: project.project_id}).then(linked => {
                        if(!linked.success){
                            pick.disabled = false;
                            pick.textContent = "This one";
                            results.prepend(makeElement('div', 'small text-danger mb-2', linked.error));
                            return;
                        }
                        let panel = document.getElementById('contentLinkPanel');
                        panel.hidden = true;
                        panel.replaceChildren();
                        contentCheck();
                    });
                };
                row.append(text, pick);
                results.appendChild(row);
            }
        })
        .catch(error => results.replaceChildren(makeElement('div', 'small text-danger', "Failed to contact the website: " + error)));
}

// Players page: who is online, from the server's own list command, asked for every 5 seconds while the page is open.
let playersGeneration = 0;
let playersData = null;
let playersBusy = false;
function playersPageInit(){
    playersGeneration++;
    playersData = null;
    playersRefresh(playersGeneration);
}
function playersRefresh(generation){
    if(generation !== playersGeneration || currentPage() !== "players" || !document.getElementById('playersPage')){
        return;
    }
    fetch('/mcservers/api/?function=players&id=' + serverId)
        .then(response => response.json())
        .then(result => {
            if(generation !== playersGeneration || !document.getElementById('playersPage')){
                return;
            }
            // A table being clicked on isn't redrawn under the mouse, it is the next time.
            if(!playersBusy){
                playersShow(result);
            }
        })
        .catch(error => playersShowStatus("Failed to contact the website: " + error, "danger"))
        .finally(() => setTimeout(() => playersRefresh(generation), 5000));
}
function playersShowStatus(text, kind){
    let status = document.getElementById('playersStatus');
    if(!status){
        return;
    }
    status.hidden = text === "";
    status.className = 'mb-2 small' + (kind ? ' text-' + kind : '');
    status.textContent = text;
}
function playersHead(name){
    // Faces by name, as servers behind a proxy only see made-up offline UUIDs. Bedrock players (".Name") have no Java skin.
    let head = makeElement('img', 'me-2 rounded-1');
    head.width = 24;
    head.height = 24;
    head.loading = "lazy";
    head.alt = "";
    head.style.imageRendering = "pixelated";
    head.style.background = "#444";
    head.src = "https://mc-heads.net/avatar/" + encodeURIComponent(name.replace(/^[.*]/, "")) + "/24";
    head.onerror = () => { head.removeAttribute('src'); head.onerror = null; };
    return head;
}
function playersArmButton(button, text, armedText, action){
    // A second click within 4 seconds does it, like deleting a backup.
    button.onclick = () => {
        if(button.dataset.armed){
            delete button.dataset.armed;
            action();
            return;
        }
        button.dataset.armed = "1";
        playersBusy = true;
        button.textContent = armedText;
        button.classList.add('active');
        setTimeout(() => {
            if(button.isConnected && button.dataset.armed){
                delete button.dataset.armed;
                button.textContent = text;
                button.classList.remove('active');
                playersBusy = false;
            }
        }, 4000);
    };
}
function playersAction(func, data, button, doneText){
    button.disabled = true;
    playersBusy = true;
    playersShowStatus("", "");
    fetch('/mcservers/api/?function=' + func + '&id=' + serverId, {method: "POST", body: JSON.stringify(data)})
        .then(response => response.json())
        .then(result => {
            playersBusy = false;
            if(!result.success){
                button.disabled = false;
                playersShowStatus(result.error || "That didn't work", "danger");
                return;
            }
            playersShowStatus(doneText, "success");
            // The list again straight away, so a kicked player goes from it.
            playersGeneration++;
            setTimeout(() => playersRefresh(playersGeneration), func === "player_unwhitelist" ? 300 : 700);
        })
        .catch(error => {
            playersBusy = false;
            button.disabled = false;
            playersShowStatus("Failed to contact the website: " + error, "danger");
        });
}
function playersShow(result){
    playersData = result;
    let summary = document.getElementById('playersSummary');
    let list = document.getElementById('playersList');
    let updated = document.getElementById('playersUpdated');
    list.replaceChildren();
    updated.textContent = result.time ? "Updated " + result.time : "";
    if(result.state !== undefined && result.state !== "online"){
        summary.textContent = result.state === "starting"
            ? "The server is starting, who is online is shown once it has."
            : "The server isn't running. Start it from the Home page to see who is online.";
        return;
    }
    if(!result.success){
        summary.textContent = result.error || "Who is online couldn't be found out.";
        return;
    }
    let players = result.players;
    let count = result.online + (result.max !== null ? " of " + result.max : "") + " player" + (result.online === 1 && result.max === null ? "" : "s");
    let whitelist = result.whitelist;
    summary.textContent = (result.proxy ? count + " connected to the proxy." : count + " online.")
        + (whitelist && !whitelist.enabled && players.length > 0 ? " The whitelist is off, so being on it makes no difference until it is turned on in Settings." : "")
        + (result.proxy && players.length < result.online ? " " + (result.online - players.length) + " still connecting to a server." : "");
    if(players.length === 0){
        list.appendChild(makeElement('p', 'text-secondary', result.proxy ? "Nobody is connected to the proxy." : "Nobody is online."));
        return;
    }

    let table = makeElement('table', 'table table-dark table-sm align-middle');
    let head = makeElement('tr');
    for(let title of ["Player", ...(result.proxy ? ["Server"] : []), ...(whitelist ? ["Whitelist"] : []), ""]){
        head.appendChild(makeElement('th', '', title));
    }
    table.appendChild(makeElement('thead')).appendChild(head);
    let body = makeElement('tbody');
    for(let player of players){
        let row = makeElement('tr');
        row.dataset.player = player.name;
        let nameCell = makeElement('td', 'text-nowrap');
        nameCell.appendChild(playersHead(player.name));
        nameCell.appendChild(makeElement('span', '', player.name));
        if(player.uuid){
            nameCell.title = player.uuid;
        }
        row.appendChild(nameCell);
        if(result.proxy){
            row.appendChild(makeElement('td', '', player.server || ""));
        }
        if(whitelist){
            row.appendChild(makeElement('td', 'small ' + (player.whitelisted ? '' : 'text-secondary'), player.whitelisted ? "On the whitelist" : "Not on it"));
        }
        let buttons = makeElement('td', 'text-end text-nowrap');
        if(result.canSend && result.servers.length > 0){
            let group = makeElement('div', 'input-group input-group-sm d-inline-flex w-auto align-middle');
            let select = makeElement('select', 'form-select form-select-sm playerSendServer');
            for(let server of result.servers){
                let option = makeElement('option', '', server);
                option.value = server;
                option.disabled = server === player.server;
                select.appendChild(option);
            }
            select.value = result.servers.find(server => server !== player.server) || "";
            select.onfocus = () => { playersBusy = true; };
            select.onblur = () => { playersBusy = false; };
            let send = makeElement('button', 'btn btn-sm btn-outline-light playerSendButton', "Send");
            send.title = "Moves the player to another of the proxy's servers";
            send.onclick = () => select.value && playersAction('player_send', {name: player.name, server: select.value}, send, "Sent " + player.name + " to " + select.value + ".");
            group.appendChild(select);
            group.appendChild(send);
            buttons.appendChild(group);
        }
        if(whitelist && player.whitelisted && player.whitelistUuid){
            let remove = makeElement('button', 'btn btn-sm btn-outline-warning ms-1 playerUnwhitelistButton', "Remove from whitelist");
            remove.title = whitelist.enabled ? "They can't join again, and are kicked now if the whitelist is enforced" : "The whitelist is off, so this only matters once it is turned on";
            playersArmButton(remove, "Remove from whitelist", "Really remove?", () => playersAction('player_unwhitelist', {name: player.name, uuid: player.whitelistUuid}, remove, "Removed " + player.name + " from the whitelist."));
            buttons.appendChild(remove);
        }
        if(result.canKick){
            let kick = makeElement('button', 'btn btn-sm btn-outline-danger ms-1 playerKickButton', "Kick");
            kick.title = "Disconnects them, they can join again";
            playersArmButton(kick, "Kick", "Really kick?", () => playersAction('player_kick', {name: player.name}, kick, "Kicked " + player.name + "."));
            buttons.appendChild(kick);
        }
        row.appendChild(buttons);
        body.appendChild(row);
    }
    table.appendChild(body);
    list.appendChild(table);
}
