// Whitelists page: one place to put players on the whitelists of any of the servers.
let whitelistServers = [];
let whitelistEditing = null;

function wlElement(tag, className, text){
    let element = document.createElement(tag);
    if(className){
        element.className = className;
    }
    if(text !== undefined){
        element.textContent = text;
    }
    return element;
}
function wlMessage(holder, text, kind){
    holder.replaceChildren(wlElement('div', 'text-' + kind, text));
}
function wlPost(fn, body){
    return fetch('/mcservers/api/?noid=true&function=' + fn, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(body)
    }).then(response => response.json());
}
function wlServerLabel(server){
    return server.id + " - " + server.name + (server.kind === "globalwhitelist" ? " (proxy)" : "") + (server.node ? " [" + server.node + "]" : "");
}
function loadWhitelists(){
    return fetch('/mcservers/api/?noid=true&function=whitelist_data')
        .then(response => response.json())
        .then(data => {
            if(!data.success){
                wlMessage(document.getElementById('whitelistServers'), data.error, "danger");
                wlMessage(document.getElementById('whitelistPlayers'), data.error, "danger");
                return;
            }
            whitelistServers = data.servers;
            renderWhitelistServers();
            renderWhitelistPlayers();
            if(whitelistEditing){
                renderWhitelistTicks();
            }
        })
        .catch(error => wlMessage(document.getElementById('whitelistServers'), "Failed to load the whitelists: " + error, "danger"));
}
function renderWhitelistServers(){
    let holder = document.getElementById('whitelistServers');
    holder.replaceChildren();
    if(whitelistServers.length === 0){
        holder.appendChild(wlElement('p', 'text-secondary', "No servers have a whitelist mcservers can change."));
        return;
    }
    for(let server of whitelistServers){
        let row = wlElement('div', 'whitelistServer');
        let name = wlElement('div', 'whitelistServerName text-truncate');
        name.appendChild(wlElement('a', 'text-light', wlServerLabel(server)));
        name.firstChild.href = "/mcservers/manager/?setPage=home&id=" + encodeURIComponent(server.id);
        name.appendChild(wlElement('div', 'small text-secondary', server.players.length + " player" + (server.players.length === 1 ? "" : "s") + (server.state === "online" ? ", running" : "")));
        row.appendChild(name);

        let toggle = wlElement('div', 'form-check form-switch mb-0');
        let box = wlElement('input', 'form-check-input');
        box.type = "checkbox";
        box.role = "switch";
        box.id = "whitelistEnabled" + server.id;
        box.checked = server.enabled === true;
        box.disabled = server.enabled === null && server.kind === "server";
        let label = wlElement('label', 'form-check-label', server.enabled === null && server.kind === "server" ? "Start it once first" : (box.checked ? "On" : "Off"));
        label.htmlFor = box.id;
        box.onchange = () => setWhitelistEnabled(server, box, label);
        toggle.appendChild(box);
        toggle.appendChild(label);
        row.appendChild(toggle);
        holder.appendChild(row);
    }
}
function setWhitelistEnabled(server, box, label){
    let enabled = box.checked;
    box.disabled = true;
    label.textContent = "Saving...";
    wlPost('whitelist_enable', {server: server.id, enabled: enabled})
        .then(result => {
            if(!result.success){
                alert("Couldn't change the whitelist of server " + server.id + ": " + result.error);
                box.checked = !enabled;
            }
            else{
                server.enabled = enabled;
            }
        })
        .catch(error => {
            alert("Couldn't change the whitelist of server " + server.id + ": " + error);
            box.checked = !enabled;
        })
        .finally(() => {
            box.disabled = false;
            label.textContent = box.checked ? "On" : "Off";
            renderWhitelistPlayers();
        });
}
// Every player on any whitelist, with the servers they are on.
function whitelistPlayerList(){
    let players = new Map();
    for(let server of whitelistServers){
        for(let player of server.players){
            if(!players.has(player.uuid)){
                players.set(player.uuid, {uuid: player.uuid, name: player.name, servers: []});
            }
            players.get(player.uuid).servers.push(server);
        }
    }
    return Array.from(players.values()).sort((a, b) => a.name.localeCompare(b.name, undefined, {sensitivity: 'base'}));
}
function renderWhitelistPlayers(){
    let holder = document.getElementById('whitelistPlayers');
    let filter = document.getElementById('whitelistFilter').value.trim().toLowerCase();
    let players = whitelistPlayerList().filter(player => filter === "" || player.name.toLowerCase().includes(filter) || player.uuid.includes(filter) || player.servers.some(server => wlServerLabel(server).toLowerCase().includes(filter)));
    holder.replaceChildren();
    if(players.length === 0){
        holder.appendChild(wlElement('p', 'text-secondary', filter === "" ? "No players are on any whitelist yet." : "No players match."));
        return;
    }
    let table = wlElement('table', 'table table-dark table-sm align-middle');
    let head = wlElement('tr');
    for(let title of ["Player", "Whitelisted on", ""]){
        head.appendChild(wlElement('th', '', title));
    }
    table.appendChild(wlElement('thead')).appendChild(head);
    let body = wlElement('tbody');
    for(let player of players){
        let row = wlElement('tr');
        let nameCell = wlElement('td');
        nameCell.appendChild(wlElement('div', '', player.name));
        nameCell.appendChild(wlElement('div', 'small text-secondary', player.uuid));
        row.appendChild(nameCell);

        let serverCell = wlElement('td');
        for(let server of player.servers){
            let badge = wlElement('span', 'badge whitelistServerBadge ' + (server.enabled ? 'text-bg-primary' : 'text-bg-secondary whitelistOff'), wlServerLabel(server));
            badge.title = server.enabled ? "The whitelist is on" : "The whitelist is off, so anyone can join this server";
            serverCell.appendChild(badge);
        }
        row.appendChild(serverCell);

        let actions = wlElement('td', 'text-end text-nowrap');
        let edit = wlElement('button', 'btn btn-sm btn-outline-light', "Change");
        edit.onclick = () => whitelistEdit({uuid: player.uuid, name: player.name});
        actions.appendChild(edit);
        let remove = wlElement('button', 'btn btn-sm btn-outline-danger ms-1', "Remove");
        remove.onclick = () => {
            if(confirm("Take " + player.name + " off every whitelist?")){
                whitelistSave({uuid: player.uuid, name: player.name}, [], remove);
            }
        };
        actions.appendChild(remove);
        row.appendChild(actions);
        body.appendChild(row);
    }
    table.appendChild(body);
    holder.appendChild(table);
}
function whitelistLookup(){
    let input = document.getElementById('whitelistPlayer');
    let found = document.getElementById('whitelistFound');
    let button = document.getElementById('whitelistLookupButton');
    let player = input.value.trim();
    if(player === ""){
        return;
    }
    button.disabled = true;
    document.getElementById('whitelistSaveResult').replaceChildren();
    wlMessage(found, "Finding " + player + "...", "secondary");
    fetch('/mcservers/api/?noid=true&function=whitelist_lookup&player=' + encodeURIComponent(player))
        .then(response => response.json())
        .then(result => {
            if(!result.success){
                wlMessage(found, result.error, "danger");
                document.getElementById('whitelistPlayerServers').hidden = true;
                whitelistEditing = null;
                return;
            }
            whitelistEdit({uuid: result.uuid, name: result.name}, result.source === "usercache" ? "Mojang couldn't be reached, so this account was found in a server's player cache." : "");
        })
        .catch(error => wlMessage(found, "Failed to find the player: " + error, "danger"))
        .finally(() => button.disabled = false);
}
function whitelistEdit(player, note){
    whitelistEditing = player;
    document.getElementById('whitelistPlayer').value = player.name;
    let found = document.getElementById('whitelistFound');
    found.replaceChildren(wlElement('div', '', player.name), wlElement('div', 'small text-secondary', player.uuid));
    if(note){
        found.appendChild(wlElement('div', 'small text-warning', note));
    }
    renderWhitelistTicks();
    document.getElementById('whitelistPlayerServers').hidden = false;
    document.getElementById('whitelistSaveResult').replaceChildren();
    document.getElementById('whitelistPlayer').scrollIntoView({block: 'nearest'});
}
function renderWhitelistTicks(){
    let holder = document.getElementById('whitelistServerTicks');
    holder.replaceChildren();
    for(let server of whitelistServers){
        let line = wlElement('div', 'form-check whitelistTick');
        let box = wlElement('input', 'form-check-input whitelistTickBox');
        box.type = "checkbox";
        box.value = server.id;
        box.id = "whitelistTick" + server.id;
        box.checked = server.players.some(p => p.uuid === whitelistEditing.uuid);
        let label = wlElement('label', 'form-check-label' + (server.enabled ? '' : ' text-secondary'), wlServerLabel(server) + (server.enabled ? "" : " (whitelist off)"));
        label.htmlFor = box.id;
        line.appendChild(box);
        line.appendChild(label);
        holder.appendChild(line);
    }
}
function whitelistTickAll(ticked){
    for(let box of document.querySelectorAll('.whitelistTickBox')){
        box.checked = ticked;
    }
}
function whitelistClearEditor(){
    whitelistEditing = null;
    document.getElementById('whitelistPlayer').value = "";
    document.getElementById('whitelistFound').replaceChildren();
    document.getElementById('whitelistPlayerServers').hidden = true;
    document.getElementById('whitelistSaveResult').replaceChildren();
}
function whitelistSavePlayer(){
    if(!whitelistEditing){
        return;
    }
    let ticked = Array.from(document.querySelectorAll('.whitelistTickBox')).filter(box => box.checked).map(box => box.value);
    whitelistSave(whitelistEditing, ticked, document.getElementById('whitelistSaveButton'));
}
function whitelistSave(player, servers, button){
    let result = document.getElementById('whitelistSaveResult');
    button.disabled = true;
    wlMessage(result, "Saving...", "secondary");
    wlPost('whitelist_set_player', {uuid: player.uuid, name: player.name, servers: servers})
        .then(saved => {
            let changed = Object.keys(saved.changed || {});
            if(!saved.success){
                wlMessage(result, "Not all changes were saved: " + saved.error, "danger");
            }
            else if(changed.length === 0){
                wlMessage(result, "Nothing needed changing.", "secondary");
            }
            else{
                let added = changed.filter(id => saved.changed[id].added);
                let removed = changed.filter(id => !saved.changed[id].added);
                let parts = [];
                if(added.length){
                    parts.push("added to " + added.join(", "));
                }
                if(removed.length){
                    parts.push("removed from " + removed.join(", "));
                }
                wlMessage(result, player.name + " was " + parts.join(" and ") + ".", "success");
            }
            return loadWhitelists();
        })
        .catch(error => wlMessage(result, "Failed to save: " + error, "danger"))
        .finally(() => button.disabled = false);
}

document.getElementById('whitelistPlayer').addEventListener('keydown', event => {
    if(event.key === "Enter"){
        event.preventDefault();
        whitelistLookup();
    }
});
loadWhitelists();
