// Nodes page: the other PCs this one passes server requests on to.
let nodesData = [];
let editingNode = null;

function nodeElement(tag, className, text){
    let element = document.createElement(tag);
    if(className){
        element.className = className;
    }
    if(text !== undefined){
        element.textContent = text;
    }
    return element;
}
function nodePost(fn, body){
    return fetch('/mcservers/api/?noid=true&function=' + fn, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(body)
    }).then(response => response.json());
}
function loadNodes(){
    fetch('/mcservers/api/?noid=true&function=nodes_list')
        .then(response => response.json())
        .then(data => {
            let holder = document.getElementById('nodesList');
            if(!data.success){
                holder.replaceChildren(nodeElement('div', 'alert alert-danger', data.error));
                return;
            }
            nodesData = data.nodes;
            renderNodes();
        })
        .catch(error => document.getElementById('nodesList').replaceChildren(nodeElement('div', 'alert alert-danger', "Failed to load the PCs: " + error)));
}
function renderNodes(){
    let holder = document.getElementById('nodesList');
    let mainVersion = nodesData.length ? nodesData[0].mcservers : null;
    let table = nodeElement('table', 'table table-dark align-middle');
    let head = nodeElement('tr');
    for(let title of ["PC", "Address", "Status", "mcservers", "Servers", ""]){
        head.appendChild(nodeElement('th', '', title));
    }
    table.appendChild(nodeElement('thead')).appendChild(head);
    let body = nodeElement('tbody');
    for(let pc of nodesData){
        let row = nodeElement('tr');
        let name = nodeElement('td');
        name.appendChild(nodeElement('i', 'bi bi-pc-display me-2'));
        name.appendChild(document.createTextNode(pc.label));
        row.appendChild(name);
        row.appendChild(nodeElement('td', 'text-secondary', pc.name === "" ? "" : pc.address + ":" + pc.port));

        let status = nodeElement('td');
        if(pc.reachable){
            status.appendChild(nodeElement('span', 'badge text-bg-success', "Connected"));
        }
        else{
            status.appendChild(nodeElement('span', 'badge text-bg-danger', "Can't be reached"));
            status.appendChild(nodeElement('div', 'small text-secondary', pc.error));
        }
        row.appendChild(status);

        let version = nodeElement('td', '', pc.mcservers || "");
        if(pc.mcservers && mainVersion && pc.mcservers !== mainVersion){
            version.appendChild(nodeElement('div', 'small text-warning', "Different from this PC"));
        }
        row.appendChild(version);
        row.appendChild(nodeElement('td', '', String(pc.servers)));

        let actions = nodeElement('td', 'text-end text-nowrap');
        if(pc.name !== ""){
            let edit = nodeElement('button', 'btn btn-sm btn-outline-light', "Change");
            edit.onclick = () => editNode(pc);
            actions.appendChild(edit);
            let remove = nodeElement('button', 'btn btn-sm btn-outline-danger ms-1', "Remove");
            remove.onclick = () => removeNode(pc, remove);
            actions.appendChild(remove);
        }
        row.appendChild(actions);
        body.appendChild(row);
    }
    table.appendChild(body);
    holder.replaceChildren(table);
    if(nodesData.length === 1){
        holder.appendChild(nodeElement('p', 'text-secondary', "No other PCs have been added yet."));
    }
}
function editNode(pc){
    editingNode = pc.name;
    document.getElementById('nodeFormTitle').textContent = "Change " + pc.name;
    let name = document.getElementById('nodeName');
    name.value = pc.name;
    name.disabled = true;
    document.getElementById('nodeAddress').value = pc.address;
    document.getElementById('nodePort').value = pc.port;
    document.getElementById('nodePassword').value = "";
    document.getElementById('nodePasswordHelp').textContent = "Leave empty to keep the saved password.";
    document.getElementById('nodeCancelButton').hidden = false;
    document.getElementById('nodeSaveResult').replaceChildren();
}
function clearNodeForm(){
    editingNode = null;
    document.getElementById('nodeFormTitle').textContent = "Add a PC";
    let name = document.getElementById('nodeName');
    name.value = "";
    name.disabled = false;
    document.getElementById('nodeAddress').value = "";
    document.getElementById('nodePort').value = "8090";
    document.getElementById('nodePassword').value = "";
    document.getElementById('nodePasswordHelp').textContent = "The password set with \"communicator2 password\" in PHP-CLI on that PC. Only a key worked out from it is saved.";
    document.getElementById('nodeCancelButton').hidden = true;
}
function saveNode(){
    let result = document.getElementById('nodeSaveResult');
    let button = document.getElementById('nodeSaveButton');
    button.disabled = true;
    result.replaceChildren(nodeElement('span', 'text-secondary', "Connecting..."));
    nodePost('node_save', {
        name: document.getElementById('nodeName').value.trim(),
        address: document.getElementById('nodeAddress').value.trim(),
        port: parseInt(document.getElementById('nodePort').value) || 0,
        password: document.getElementById('nodePassword').value
    })
        .then(saved => {
            if(!saved.success){
                result.replaceChildren(nodeElement('span', 'text-danger', "Not saved: " + saved.error));
                return;
            }
            let count = saved.servers.length;
            result.replaceChildren(nodeElement('span', 'text-success', "Saved. It has " + count + " server" + (count === 1 ? "" : "s") + (count ? ": " + saved.servers.join(", ") : "") + "."));
            clearNodeForm();
            loadNodes();
        })
        .catch(error => result.replaceChildren(nodeElement('span', 'text-danger', "Failed to save: " + error)))
        .finally(() => button.disabled = false);
}
function removeNode(pc, button){
    if(!confirm("Remove " + pc.name + "? Its servers keep running on that PC, but won't be shown or managed here any more.")){
        return;
    }
    button.disabled = true;
    nodePost('node_remove', {name: pc.name})
        .then(removed => {
            if(!removed.success){
                alert("Couldn't remove " + pc.name + ": " + removed.error);
            }
            if(editingNode === pc.name){
                clearNodeForm();
            }
            loadNodes();
        })
        .catch(error => alert("Couldn't remove " + pc.name + ": " + error))
        .finally(() => button.disabled = false);
}
loadNodes();
