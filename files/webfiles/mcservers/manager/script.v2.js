let serverId = document.getElementById('globalServerId').textContent;
let consoleCursor = 0;          // the console line number shown up to, the home page sets it back to 0 when it is shown
let consoleGeneration = 0;      // goes up each time the home page is shown, so replies to requests from before are ignored
let commandHistory = [];
let commandHistoryIndex = 0;
const consoleMaxLines = 2000;
let serverInfo = JSON.parse(ajax_mcserver('/mcservers/api/?function=serverInfo&id=' + serverId));

function setContentPage(pageName){
    document.getElementById('contentPageName').textContent = pageName;
    ajax('/mcservers/api/?function=manager_page_' + encodeURIComponent(pageName) + '&id=' + serverId,'content');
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
function showServerStats(stats){
    let memoryPercent = (stats['memory']/serverInfo['run']['maxMem'])*100;
    let memoryUsageBar = document.getElementById('servermemoryusage');
    if(!memoryUsageBar){
        return;
    }
    memoryUsageBar.style.width = memoryPercent + "%";
    if(memoryPercent > 90){
        memoryUsageBar.style.backgroundColor = "red";
    }
    else if(memoryPercent > 75){
        memoryUsageBar.style.backgroundColor = "orange";
    }
    else{
        memoryUsageBar.style.backgroundColor = "lime";
    }
    document.getElementById('servermemorytext').textContent = "Memory: " + Math.round(memoryPercent) + "%";

    let cpuUsageBar = document.getElementById('servercpuusage');
    cpuUsageBar.style.width = stats['cpu'] + "%";
    if(stats['cpu'] > 90){
        cpuUsageBar.style.backgroundColor = "red";
    }
    else if(stats['cpu'] > 80){
        cpuUsageBar.style.backgroundColor = "orange";
    }
    else{
        cpuUsageBar.style.backgroundColor = "lime";
    }
    document.getElementById('servercputext').textContent = "CPU: " + Math.round(stats['cpu']) + "%";

    let statebutton = document.getElementById('statebutton');
    if(stats['state'] === "stopped"){
        statebutton.style.backgroundColor = "red";
        statebutton.innerHTML = "Start Server";
    }
    else if(stats['state'] === "starting"){
        statebutton.style.backgroundColor = "orange";
        statebutton.innerHTML = "Starting...";
    }
    else if(stats['state'] === "online"){
        statebutton.style.backgroundColor = "lime";
        statebutton.innerHTML = "Stop Server";
    }
    else if(stats['state'] === "stopping"){
        statebutton.style.backgroundColor = "orange";
        statebutton.innerHTML = "Stopping...";
    }
    else if(stats['state'] === "backup"){
        statebutton.style.backgroundColor = "blue";
        statebutton.innerHTML = "Backing up";
    }
    else{
        statebutton.style.backgroundColor = "lightgrey";
        statebutton.innerHTML = "Unknown";
    }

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
    if(statebutton.innerHTML === "Stop Server"){
        statebutton.innerHTML = "Stopping...";
        statebutton.style.backgroundColor = "orange";
        ajax_mcserver('/mcservers/api/?function=stop_server&id=' + serverId);
    }
    else if(statebutton.innerHTML === "Start Server"){
        statebutton.innerHTML = "Starting...";
        statebutton.style.backgroundColor = "orange";
        ajax_mcserver('/mcservers/api/?function=start_server&id=' + serverId);
    }
    else{
        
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
function modrinthContentLoadResultVersions(projectId,projectNameEncoded){
    document.getElementById('modrinthContentSearchButton').removeAttribute('onclick');
    document.getElementById('modrinthContentSearchBar').removeAttribute('onkeyup');
    document.getElementById('modrinthContentSearchButtonImage').style.opacity = "50%";
    document.getElementById('modrinthContentSearchBar').disabled = true;
    document.getElementById('modrinthContentSearchBar').value = decodeInString(projectNameEncoded);
    ajax('/mcservers/api/?function=modrinthContentLoadResultVersions&id=' + serverId + '&projectId=' + encodeURIComponent(projectId) + '&type=' + modrinthContentType,'modrinthContentSearchResults',0);
}
function modrinthContentApply(projectId, projectVersion){
    ajax('/mcservers/api/?function=modrinthContentApply&id=' + serverId + '&projectId=' + encodeURIComponent(projectId) + '&projectVersion=' + encodeURIComponent(projectVersion) + '&type=' + modrinthContentType,'modrinthContentSearchResults',0);
    setTimeout(() => {
        document.getElementById('modrinthContentSearchButton').onclick = function (){modrinthContentSearch();};
        document.getElementById('modrinthContentSearchBar').onkeyup = function(){modrinthContentSearchDebounced();};
        document.getElementById('modrinthContentSearchButtonImage').style.opacity = "100%";
        document.getElementById('modrinthContentSearchBar').disabled = false;
        document.getElementById('modrinthContentSearchBar').value = "";
    }, 500);
}

function updateVersions(type, min=null){
    let url = "/mcservers/api/?function=listVersions&noid=true&type=" + encodeURIComponent(type);

    const channels = document.getElementById("channels");
    if(channels){
        url += "&channel=" + encodeURIComponent(channels.value);
    }

    if(min){
        url += "&min=" + encodeURIComponent(min);
    }

    ajax(url, "versions");
}
function updateSpecialVersions(type){
    let url = "/mcservers/api/?function=listSpecialVersions&noid=true&type=" + encodeURIComponent(type) + "&version=" + encodeURIComponent(document.getElementById("versions").value);

    const channels = document.getElementById("channels");
    if(channels){
        url += "&channel=" + encodeURIComponent(channels.value);
    }

    ajax(url, "specialversions");
}