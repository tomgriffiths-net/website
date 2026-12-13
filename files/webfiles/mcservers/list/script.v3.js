// Servers list: live states, start/stop buttons, and the memory bar.
const stateLooks = {
    stopped: {text: "Stopped", badge: "text-bg-secondary", button: "Start", buttonClass: "btn-success"},
    starting: {text: "Starting", badge: "text-bg-warning", button: "Starting...", buttonClass: "btn-outline-secondary", busy: true},
    online: {text: "Online", badge: "text-bg-success", button: "Stop", buttonClass: "btn-outline-danger"},
    stopping: {text: "Stopping", badge: "text-bg-warning", button: "Stopping...", buttonClass: "btn-outline-secondary", busy: true},
    backup: {text: "Backing up", badge: "text-bg-info", button: "Backing up", buttonClass: "btn-outline-secondary", busy: true}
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
function showMemory(memory){
    let total = document.getElementById('memoryTotalText');
    if(!memory || !memory.total){
        total.textContent = "The computer's memory couldn't be read";
        return;
    }
    listMemory = memory.perServer || {};
    for(let serverId of Object.keys(listStates)){
        showServerMemory(serverId);
    }
    let percent = mb => (mb / memory.total * 100) + "%";
    let free = memory.available;
    total.textContent = formatMB(memory.total - free) + " used of " + formatMB(memory.total);

    // The Minecraft part is split into one piece per running server, so hovering shows which is which.
    let serversPart = document.getElementById('memoryServersPart');
    serversPart.style.width = percent(memory.servers);
    serversPart.replaceChildren();
    let ids = Object.keys(listMemory).sort((a, b) => listMemory[b] - listMemory[a]);
    for(let serverId of ids){
        let piece = document.createElement('div');
        piece.className = "memoryPiece";
        piece.style.width = (memory.servers ? listMemory[serverId] / memory.servers * 100 : 0) + "%";
        let card = document.getElementById('server' + serverId);
        piece.title = (card ? card.dataset.name + " (" + serverId + ")" : "Server " + serverId) + ": " + formatMB(listMemory[serverId]);
        serversPart.appendChild(piece);
    }
    document.getElementById('memoryOtherPart').style.width = percent(memory.other);
    document.getElementById('memoryServersText').textContent = formatMB(memory.servers);
    document.getElementById('memoryOtherText').textContent = formatMB(memory.other);
    document.getElementById('memoryFreeText').textContent = formatMB(free);
}
