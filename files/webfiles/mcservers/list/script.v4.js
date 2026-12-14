// Servers list: live states, start/stop buttons, and the memory bar.
const stateLooks = {
    stopped: {text: "Stopped", badge: "text-bg-secondary", button: "Start", buttonClass: "btn-success"},
    starting: {text: "Starting", badge: "text-bg-warning", button: "Starting...", buttonClass: "btn-outline-secondary", busy: true},
    online: {text: "Online", badge: "text-bg-success", button: "Stop", buttonClass: "btn-outline-danger"},
    stopping: {text: "Stopping", badge: "text-bg-warning", button: "Stopping...", buttonClass: "btn-outline-secondary", busy: true},
    backup: {text: "Backing up", badge: "text-bg-info", button: "Backing up", buttonClass: "btn-outline-secondary", busy: true},
    unreachable: {text: "PC offline", badge: "text-bg-dark border border-secondary", button: "Start", buttonClass: "btn-outline-secondary", busy: true},
    moving: {text: "Moving", badge: "text-bg-info", button: "Moving...", buttonClass: "btn-outline-secondary", busy: true},
    restoring: {text: "Restoring", badge: "text-bg-info", button: "Restoring...", buttonClass: "btn-outline-secondary", busy: true}
};
let listStates = {};
let listMemory = {};

function listInit(states){
    for(let [serverId, state] of Object.entries(states)){
        setState(serverId, state);
    }
    listRefresh();
    setInterval(listRefresh, 3000);
}
function formatMB(mb){
    return mb >= 1024 ? (mb / 1024).toFixed(1) + " GB" : Math.round(mb) + " MB";
}
function setState(serverId, state){
    listStates[serverId] = state;
    let look = stateLooks[state] || {text: state ? state : "Unknown", badge: "text-bg-dark", button: "...", buttonClass: "btn-outline-secondary", busy: true};
    let badge = document.getElementById('server' + serverId + 'state');
    let button = document.getElementById('server' + serverId + 'statebutton');
    if(!badge || !button){
        return;
    }
    badge.className = "badge stateBadge " + look.badge;
    badge.textContent = look.text;
    button.className = "btn btn-sm ms-auto stateButton " + look.buttonClass;
    button.textContent = look.button;
    button.disabled = Boolean(look.busy);
    showServerMemory(serverId);
}
function showServerMemory(serverId){
    let card = document.getElementById('server' + serverId);
    let text = document.getElementById('server' + serverId + 'memory');
    if(!card || !text){
        return;
    }
    let maxMem = parseInt(card.dataset.maxmem) || 0;
    let used = listMemory[serverId];
    if(used !== undefined && listStates[serverId] !== "stopped"){
        text.textContent = formatMB(used) + (maxMem ? " of " + formatMB(maxMem) : "");
    }
    else{
        text.textContent = maxMem ? formatMB(maxMem) + " max" : "";
    }
}
function changeState(serverId){
    let state = listStates[serverId];
    let action = state === "online" ? "stop_server" : (state === "stopped" ? "start_server" : null);
    if(!action){
        return;
    }
    setState(serverId, action === "stop_server" ? "stopping" : "starting");
    fetch('/mcservers/api/?function=' + action + '&id=' + encodeURIComponent(serverId))
        .finally(() => setTimeout(listRefresh, 500));
}
function listRefresh(){
    fetch('/mcservers/api/?noid=true&function=list_status')
        .then(response => response.json())
        .then(data => {
            // A server that moved to another PC belongs in another section of the page.
            for(let [serverId, node] of Object.entries(data.nodes || {})){
                let section = document.getElementById('server' + serverId)?.closest('.pcSection');
                if(section && section.dataset.node !== node && data.states[serverId] !== "moving"){
                    window.location.reload();
                    return;
                }
            }
            for(let [serverId, state] of Object.entries(data.states || {})){
                // A click shows starting/stopping straight away, the manager says so a moment later.
                if(state !== listStates[serverId]){
                    setState(serverId, state);
                }
            }
            showMemory(data.memory);
        })
        .catch(error => console.log("Failed to refresh the servers: " + error));
}
// memory is ['nodes' => one overview per PC], each section of the page shows its own PC.
function showMemory(memory){
    listMemory = {};
    for(let pc of (memory && memory.nodes) || []){
        Object.assign(listMemory, pc.perServer || {});
    }
    for(let serverId of Object.keys(listStates)){
        showServerMemory(serverId);
    }
    for(let pc of (memory && memory.nodes) || []){
        let section = document.querySelector('.pcSection[data-node="' + CSS.escape(pc.node) + '"]');
        if(section){
            showPcMemory(section, pc);
        }
    }
}
function showPcMemory(section, pc){
    let total = section.querySelector('.memoryTotalText');
    if(!pc.reachable){
        total.textContent = "Can't be reached";
        section.querySelector('.memoryServersPart').style.width = "0%";
        section.querySelector('.memoryOtherPart').style.width = "0%";
        return;
    }
    if(!pc.total){
        // Why is in PHP-CLI's log on that PC too.
        total.textContent = "The memory couldn't be read" + (pc.problem ? " (hover for why)" : "");
        total.title = pc.problem || "";
        return;
    }
    total.title = "";
    let percent = mb => (mb / pc.total * 100) + "%";
    total.textContent = formatMB(pc.total - pc.available) + " used of " + formatMB(pc.total);

    // The Minecraft part is split into one piece per running server, so hovering shows which is which.
    let serversPart = section.querySelector('.memoryServersPart');
    serversPart.style.width = percent(pc.servers);
    serversPart.replaceChildren();
    let perServer = pc.perServer || {};
    for(let serverId of Object.keys(perServer).sort((a, b) => perServer[b] - perServer[a])){
        let piece = document.createElement('div');
        piece.className = "memoryPiece";
        piece.style.width = (pc.servers ? perServer[serverId] / pc.servers * 100 : 0) + "%";
        let card = document.getElementById('server' + serverId);
        piece.title = (card ? card.dataset.name + " (" + serverId + ")" : "Server " + serverId) + ": " + formatMB(perServer[serverId]);
        serversPart.appendChild(piece);
    }
    section.querySelector('.memoryOtherPart').style.width = percent(pc.other);
    section.querySelector('.memoryServersText').textContent = formatMB(pc.servers);
    section.querySelector('.memoryOtherText').textContent = formatMB(pc.other);
    section.querySelector('.memoryFreeText').textContent = formatMB(pc.available);
}
