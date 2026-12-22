<?php
class website{
    // Apache server ids this hoster started (or found already running), id => true.
    private static $apacheServers = [];
    private static $logCollectors = [];

    public static function init():void{
        $defaultSettings = [
            'autoStartSites'  => []
        ];

        foreach($defaultSettings as $settingName => $settingValue){
            settings::set($settingName, $settingValue, false);
        }

        self::removeMysqlServers();
    }
    public static function command($line):void{
        $lines = explode(" ", trim($line));
        if($lines[0] === "start" || $lines[0] === "stop" || $lines[0] === "update"){
            if(!isset($lines[1])){
                echo "No site id provided!\n";
                return;
            }
            $siteId = intval($lines[1]);
            if(!settings::isset('sites/' . $siteId)){
                echo "Unknown site id!\n";
                return;
            }

            if($lines[0] === "start"){
                self::startSite($siteId);
            }
            elseif($lines[0] === "stop"){
                self::stopSite($siteId);
            }
            else{
                self::updateSite($siteId);
            }
        }
        elseif($lines[0] === "list"){
            $columnTitles = ["Site ID"=>7, "Name"=>15, "Path"=>50, "Servers"=>30];
            $rowsData = [];
            foreach(self::listSites() as $siteId => $siteData){
                $servers = [];
                foreach($siteData['servers'] ?? [] as $server){
                    if(($server['type'] ?? '') === "apache"){
                        $servers[] = "apache(" . $server['apacheIndex'] . ")";
                    }
                }
                if(!empty($siteData['logsCollector'])){
                    $servers[] = "logs";
                }
                $rowsData[] = [$siteId, $siteData['name'] ?? '', $siteData['path'] ?? '', implode(", ", $servers)];
            }
            echo commandline_list::table($columnTitles, $rowsData);
        }
        elseif($lines[0] === "create"){
            if(is_dir("mywebsite")){
                mklog(2, "Unable to create default site as is has already been created");
                return;
            }

            while(true){
                echo "Please enter a password for the website:\n";
                $password = user_input::await();
                echo "Repeat:\n";
                $password2 = user_input::await();
                if($password === $password2 && is_string($password) && $password !== ""){
                    break;
                }
                echo "Passwords do not match!\n";
            }

            $siteid = self::newSite(false, false, false, false, false, false, true, "MySite", $password);

            if(!is_int($siteid)){
                mklog(2, 'Failed to create the site');
                return;
            }

            echo "Site ID: " . $siteid . ", it runs on port " . apachemgr::getServerPort(self::listSites()[$siteid]['servers'][0]['apacheIndex']) . "\n";
        }
        else{
            echo "Unknown command!\n";
        }
    }
    //Actions
    /**
     * Creates a new website with its files in place and an apache server for it.
     *
     * @return integer|false The site id on success or false on failure.
     */
    public static function newSite(string|false $apacheRoot=false, string|false $directory=false, string|false $filesurl=false, string|false $filesdir=false, string|false $logsdir=false, string|false $tempdir=false, bool $communicator=false, string $name="MySite", string $password="1234"):int|false{
        $siteId = 1;
        while(settings::isset("sites/" . $siteId)){
            $siteId ++;
        }

        $cwd = getcwd();
        $dir = is_string($directory) ? $directory : self::path($cwd, "mywebsite");

        $copyfiles = !is_dir($dir);
        if(!files::ensureFolder($dir)){
            mklog(2, 'Failed to create site folder ' . $dir);
            return false;
        }
        $dir = realpath($dir);

        if(!is_string($filesdir)){
            $filesdir = self::path($dir, 'website', 'files');
        }

        if($copyfiles){
            if(!self::copyFiles($dir, $filesdir)){
                mklog(2, 'Failed to copy some site files');
                return false;
            }
        }

        $apacheNumber = apachemgr::newServer(self::path($dir, "website"), $name, $apacheRoot);
        if(!is_int($apacheNumber)){
            mklog(2, 'Failed to create apache server');
            return false;
        }

        $websettings['debug'] = true;
        $websettings['filesurl'] = is_string($filesurl) ? $filesurl : '/files';
        $websettings['localdir'] = self::path($dir, 'localdata');
        $websettings['version'] = 1;
        $websettings['site-index'] = $siteId;
        $logsdirFinal = is_string($logsdir) ? $logsdir : self::path($cwd, 'logs', 'websites', (string) $siteId);
        $websettings['verbose-logging'] = false;
        $websettings['filesdir'] = $filesdir;
        $websettings['tempdir'] = is_string($tempdir) ? $tempdir : self::path($cwd, 'temp', 'websites', (string) $siteId);
        $websettings['php-exec-path'] = PHP_BINARY;
        $websettings['cli-root'] = $cwd;
        $websettings['communicator2'] = self::communicator2Settings();
        $websettings['password'] = password_hash($password, PASSWORD_DEFAULT);

        if(!json::writeFile(self::path($dir, 'localdata', 'settings.json'), $websettings, true)){
            mklog(2, 'Failed to save site settings into website folder');
            return false;
        }

        if(!self::setSettingsFileLocation($dir)){
            return false;
        }

        if(!self::setPhpExtensionDir()){
            return false;
        }

        if(!settings::set('sites/' . $siteId, [
            'name'=>$name,
            'path'=>$dir,
            'filesdir'=>$filesdir,
            'logsdir'=>$logsdirFinal,
            'tempdir'=>$websettings['tempdir'],
            "servers"=>[
                [
                    "type"=>"apache",
                    "apacheIndex"=>$apacheNumber
                ]
            ],
            "logsCollector"=>true,
            "communicator"=>$communicator
        ])){
            mklog(2, 'Failed to save site settings');
            return false;
        }

        mklog(1, 'Created site ' . $siteId);

        return $siteId;
    }
    /**
     * Tells the hoster in communicator2_server to start a site.
     */
    public static function startSite(int $siteId):bool{
        return self::sendCommandBool('startSite', [$siteId]);
    }
    /**
     * Tells the hoster in communicator2_server to stop a site.
     */
    public static function stopSite(int $siteId):bool{
        return self::sendCommandBool('stopSite', [$siteId]);
    }
    /**
     * Updates a website's files to the built in site files, its localdata (settings and headers) is kept.
     */
    public static function updateSite(int $siteId):bool{
        $settings = settings::read('sites/' . $siteId);
        if(!is_array($settings)){
            mklog(2, 'Could not find site ' . $siteId);
            return false;
        }

        echo "\n  communicator2_server may have to be restarted if it contains outdated code.\n\n";

        mklog(1, 'Copying site files for site ' . $siteId);
        if(!self::copyFiles($settings['path'], $settings['filesdir'], true)){
            mklog(2, 'Failed to copy some site files');
            return false;
        }

        return self::setSettingsFileLocation($settings['path']) && self::syncSiteSettings($settings['path']);
    }
    /**
     * Stops and deletes a site from the settings, its files are kept.
     *
     * @param integer $siteId The site id.
     * @param boolean $deleteApacheServers Also remove the site's apache servers from apachemgr (their logs folders are kept).
     * @return boolean Indicates success.
     */
    public static function removeSite(int $siteId, bool $deleteApacheServers=true):bool{
        $siteData = settings::read('sites/' . $siteId);
        if(!is_array($siteData)){
            mklog(2, 'Could not find site ' . $siteId);
            return false;
        }

        self::stopSite($siteId);

        if($deleteApacheServers){
            foreach($siteData['servers'] ?? [] as $server){
                if(($server['type'] ?? '') === "apache" && !apachemgr::deleteServer($server['apacheIndex'])){
                    mklog(2, 'Failed to delete apache server ' . $server['apacheIndex'] . ' of site ' . $siteId);
                }
            }
        }

        $autoStarts = settings::read('autoStartSites');
        if(is_array($autoStarts) && in_array($siteId, $autoStarts, true)){
            settings::set('autoStartSites', array_values(array_diff($autoStarts, [$siteId])), true);
        }

        return settings::unset('sites/' . $siteId);
    }
    //Hoster
    /**
     * Sends a command to the website hoster in communicator2_server.
     *
     * @return array|false ['success'=>bool, 'error'=>string, 'data'=>array], or false if communicator2_server could not be reached.
     */
    public static function sendCommand(string $action, array $sites=[], array $servers=[]):array|false{
        foreach([$sites, $servers] as $list){
            if(!array_is_list($list)){
                mklog(2, 'Non list site or server list passed');
                return false;
            }
            foreach($list as $id){
                if(!is_int($id)){
                    mklog(2, 'Non integer site or server id passed');
                    return false;
                }
            }
        }

        $response = communicator2::call("website.hosterRun", [$action, $sites, $servers]);

        if(!is_array($response)){
            return false;
        }

        return $response;
    }
    /**
     * Sends a command to the website hoster in communicator2_server.
     *
     * @return boolean Whether it succeeded, errors are logged.
     */
    public static function sendCommandBool(string $command, array $sites=[], array $servers=[]):bool{
        $response = self::sendCommand($command, $sites, $servers);
        if(!is_array($response)){
            mklog(2, 'Failed to send command to site hoster');
            return false;
        }

        if(!$response['success']){
            mklog(2, empty($response['error']) ? 'Generic failure' : 'Failed with error: ' . $response['error']);
            return false;
        }

        return true;
    }
    public static function hoster_startAutostarts():bool{
        if(!self::calledByCommunicatorServer()){
            mklog(1, 'You cannot call the hoster_startAutostarts outside of communicator2_server');
            return false;
        }

        $autoStarts = settings::read('autoStartSites');
        if(!is_array($autoStarts)){
            mklog(2, 'Failed to read autostart settings');
            return false;
        }

        foreach($autoStarts as $siteId){
            if(!is_int($siteId)){
                continue;
            }
            $siteData = settings::read('sites/' . $siteId);
            if(!is_array($siteData)){
                mklog(2, 'Cannot automatically start site ' . $siteId . ' as it does not exist');
                continue;
            }

            $response = ['success' => false, 'error' => ''];
            if(!self::hoster_startSite($siteId, $siteData, $response)){
                mklog(2, 'Failed to automatically start site ' . $siteId . (empty($response['error']) ? '' : ': ' . $response['error']));
            }
        }

        return true;
    }
    public static function hoster_checkStuff():void{
        if(!self::calledByCommunicatorServer()){
            mklog(1, 'You cannot call the hoster_checkStuff outside of communicator2_server');
            return;
        }

        foreach(array_keys(self::$apacheServers) as $apacheIndex){
            if(!apachemgr::isRunning($apacheIndex)){
                mklog(2, 'Apache server ' . $apacheIndex . ' has stopped unexpectedly');
                unset(self::$apacheServers[$apacheIndex]);
            }
        }

        self::hoster_logCollectors();
    }
    public static function hoster_run(string $action, array $sites, array $servers):array{
        $response = [
            'success' => false,
            'error' => '',
            'data' => [],
        ];

        if(!self::calledByCommunicatorServer()){
            mklog(1, 'You cannot call the hoster_run outside of communicator2_server');
            $response['error'] = 'You cannot call the hoster_run outside of communicator2_server';
            return $response;
        }

        if(!array_is_list($sites) || !array_is_list($servers)){
            mklog(1, 'Received unexpected message');
            return $response;
        }

        $sitesList = [];
        foreach($sites as $siteId){
            if(!is_int($siteId)){
                $response['error'] = 'Found a non integer site number';
                return $response;
            }

            $siteData = settings::read('sites/' . $siteId);
            if(!is_array($siteData)){
                $response['error'] = 'Could not find site ' . $siteId;
                return $response;
            }

            $sitesList[$siteId] = $siteData;
        }

        // A negative server number is the site's logs collector.
        foreach($servers as $server){
            if(!is_int($server)){
                $response['error'] = 'Found a non integer server number';
                return $response;
            }
            if(empty($sitesList)){
                $response['error'] = 'No sites specified for servers';
                return $response;
            }
            foreach($sitesList as $siteId => $siteData){
                if($server < 0 ? empty($siteData['logsCollector']) : !isset($siteData['servers'][$server])){
                    $response['error'] = $server < 0 ? 'Site ' . $siteId . ' does not have logsCollector enabled' : 'Could not find server ' . $server . ' in site ' . $siteId;
                    return $response;
                }
            }
        }

        if($action === "startSite"){
            foreach($sitesList as $siteId => $siteData){
                if(!self::hoster_startSite($siteId, $siteData, $response)){
                    return $response;
                }
            }
            $response['success'] = true;
        }
        elseif($action === "stopSite"){
            foreach($sitesList as $siteId => $siteData){
                foreach($siteData['servers'] ?? [] as $server){
                    if(!self::hoster_stopServer($server, $response)){
                        return $response;
                    }
                }
                self::hoster_disableLogCollector($siteId);
            }
            $response['success'] = true;
        }
        elseif($action === "exit"){
            foreach(array_keys(self::$apacheServers) as $apacheId){
                if(!self::hoster_stopApacheServer($apacheId, $response)){
                    return $response;
                }
            }
            foreach(array_keys(self::$logCollectors) as $siteId){
                self::hoster_disableLogCollector($siteId);
            }
            $response['success'] = true;
        }
        elseif($action === "getRunningServers" || $action === "getStatuses"){
            $running = self::hoster_runningServers();
            $response['success'] = true;
            $response['data'] = ($action === "getStatuses") ? self::hoster_siteStates($running) : $running;
        }
        elseif($action === "startServer" || $action === "stopServer"){
            $start = $action === "startServer";
            foreach($sitesList as $siteId => $siteData){
                foreach($servers as $server){
                    if($server < 0){
                        $changed = $start ? self::hoster_enableLogCollector($siteId, $siteData) : self::hoster_disableLogCollector($siteId);
                        if(!$changed){
                            $response['error'] = 'LogCollector ' . ($start ? 'is already' : 'was not') . ' running for site ' . $siteId;
                            return $response;
                        }
                    }
                    elseif(!($start ? self::hoster_startServer($siteData['servers'][$server], $response) : self::hoster_stopServer($siteData['servers'][$server], $response))){
                        return $response;
                    }
                }
            }
            $response['success'] = true;
        }
        else{
            mklog(2, 'Received an unknown command');
            $response['error'] = 'Unknown command';
        }

        return $response;
    }
    /**
     * Which servers are running: ['apache' => [ids], 'logCollectors' => [site ids]].
     */
    private static function hoster_runningServers():array{
        $running = ['apache' => [], 'logCollectors' => array_keys(self::$logCollectors)];
        foreach(self::listSites() as $siteData){
            foreach($siteData['servers'] ?? [] as $server){
                if(($server['type'] ?? '') === "apache" && !in_array($server['apacheIndex'], $running['apache'], true) && apachemgr::isRunning($server['apacheIndex'])){
                    $running['apache'][] = $server['apacheIndex'];
                }
            }
        }
        return $running;
    }
    /**
     * Turns the running servers into ['servers' => [site id => [running server numbers, -1 for the logs collector]], 'sites' => [site id => "on", "off" or "onish"]].
     */
    private static function hoster_siteStates(array $running):array{
        $runningServers = [];
        $siteStates = [];
        foreach(self::listSites() as $siteId => $siteData){
            $states = [];

            if(!empty($siteData['logsCollector'])){
                $on = in_array($siteId, $running['logCollectors'], true);
                $states[] = $on;
                if($on){
                    $runningServers[$siteId][] = -1;
                }
            }

            foreach($siteData['servers'] ?? [] as $serverNumber => $server){
                if(($server['type'] ?? '') !== "apache"){
                    continue;
                }
                $on = in_array($server['apacheIndex'], $running['apache'], true);
                $states[] = $on;
                if($on){
                    $runningServers[$siteId][] = $serverNumber;
                }
            }

            if(!empty($states)){
                $siteStates[$siteId] = !in_array(false, $states, true) ? "on" : (in_array(true, $states, true) ? "onish" : "off");
            }
        }

        return [
            'servers' => $runningServers,
            'sites' => $siteStates
        ];
    }
    private static function hoster_startApacheServer(int $apacheId, array &$response):bool{
        // Already running, e.g. left running when communicator2_server last stopped.
        if(apachemgr::isRunning($apacheId)){
            self::$apacheServers[$apacheId] = true;
            return true;
        }

        mklog(1, 'Starting apache server ' . $apacheId);
        if(!apachemgr::start($apacheId)){
            $response['error'] = 'Failed to start apache server ' . $apacheId;
            return false;
        }

        self::$apacheServers[$apacheId] = true;
        return true;
    }
    private static function hoster_stopApacheServer(int $apacheId, array &$response):bool{
        unset(self::$apacheServers[$apacheId]);

        if(!apachemgr::isRunning($apacheId)){
            return true;
        }

        // Not graceful: a graceful stop waits for requests being served to finish, and the request asking for the stop
        // is often one of them (the website's own stop button), which would only finish once the stop had.
        mklog(1, 'Stopping apache server ' . $apacheId);
        $exit = apachemgr::stop($apacheId, false);
        if($exit === false){
            $response['error'] = 'Failed to stop apache server ' . $apacheId;
            return false;
        }
        if($exit !== 0){
            mklog(2, 'Apache server ' . $apacheId . ' exited with code ' . $exit);
        }
        return true;
    }
    private static function hoster_logCollectors():void{
        foreach(self::$logCollectors as $siteId => $logCollector){
            if((time() - $logCollector['lasttime']) < 60){
                continue;
            }
            self::$logCollectors[$siteId]['lasttime'] = time();

            $templogsDir = self::path($logCollector['tempdir'], "logs");

            if(!files::ensureFolder($logCollector['logsdir']) || !files::ensureFolder($templogsDir)){
                mklog(2, 'Failed to create log folders for site ' . $siteId);
                continue;
            }

            $templogs = glob($templogsDir . DIRECTORY_SEPARATOR . "*.txt");
            if(!is_array($templogs)){
                mklog(2, 'Failed to get list of files from ' . $templogsDir);
                continue;
            }

            // Logs written by the site are named <microtime>-<type>.txt, and go into <logsdir>/<type>/<year>-<month>.txt.
            foreach($templogs as $templog){
                $logtype = pathinfo($templog, PATHINFO_FILENAME);
                $logtype = substr($logtype, strrpos($logtype, "-") + 1);
                if(preg_match('/^[\w]+$/', $logtype) !== 1){
                    continue;
                }

                $typeFolder = self::path($logCollector['logsdir'], $logtype);
                if(!files::ensureFolder($typeFolder)){
                    mklog(2, 'Failed to create directory ' . $typeFolder);
                    continue;
                }

                $templogContents = file_get_contents($templog);
                if(!is_string($templogContents)){
                    mklog(2, 'Failed to read file ' . $templog);
                    continue;
                }

                $logfile = self::path($typeFolder, date('Y-m') . ".txt");
                if(file_put_contents($logfile, $templogContents, FILE_APPEND) === false){
                    mklog(2, 'Failed to add log to main log file ' . $logfile);
                    continue;
                }

                if(!unlink($templog)){
                    mklog(2, 'Failed to remove old temporary log ' . $templog);
                }
            }
        }
    }
    private static function hoster_startServer(array $serverData, array &$response):bool{
        if(($serverData['type'] ?? '') === "apache"){
            return self::hoster_startApacheServer($serverData['apacheIndex'], $response);
        }
        mklog(2, 'Unknown server type: ' . ($serverData['type'] ?? 'none'));
        return true;
    }
    private static function hoster_stopServer(array $serverData, array &$response):bool{
        if(($serverData['type'] ?? '') === "apache"){
            return self::hoster_stopApacheServer($serverData['apacheIndex'], $response);
        }
        mklog(2, 'Unknown server type: ' . ($serverData['type'] ?? 'none'));
        return true;
    }
    private static function hoster_enableLogCollector(int $siteId, array $siteData):bool{
        if(isset(self::$logCollectors[$siteId])){
            return false;
        }

        self::$logCollectors[$siteId] = [
            'logsdir' => $siteData['logsdir'],
            'tempdir' => $siteData['tempdir'],
            'lasttime' => 0
        ];
        mklog(1, 'Enabled logs collector for site ' . $siteId);

        return true;
    }
    private static function hoster_disableLogCollector(int $siteId):bool{
        if(!isset(self::$logCollectors[$siteId])){
            return false;
        }
        unset(self::$logCollectors[$siteId]);
        mklog(1, 'Disabled logs collector for site ' . $siteId);
        return true;
    }
    private static function hoster_startSite(int $siteId, array $siteData, array &$response):bool{
        if(empty($siteData['servers']) || !is_array($siteData['servers'])){
            $response['error'] = 'The specified site has no servers';
            return false;
        }
        // Its pages need this PC's communicator2 key, which changes with the password.
        if(is_string($siteData['path'] ?? null)){
            self::syncSiteSettings($siteData['path']);
        }

        $return = true;
        foreach($siteData['servers'] as $server){
            if(!self::hoster_startServer($server, $response)){
                $return = false;
            }
        }

        if(!empty($siteData['logsCollector'])){
            self::hoster_enableLogCollector($siteId, $siteData);
        }

        return $return;
    }
    /**
     * The hoster's functions may only run inside communicator2_server, as that is the process that keeps the servers.
     */
    private static function calledByCommunicatorServer():bool{
        return class_exists('communicator2_server', false) && communicator2_server::isServing();
    }
    /**
     * What a site's pages need to reach this PC's communicator2_server: where protocol.php is, the key, and the port.
     */
    private static function communicator2Settings():array{
        $protocol = dirname((string) (new ReflectionClass('communicator2'))->getFileName()) . DIRECTORY_SEPARATOR . "protocol.php";
        return [
            'protocol' => $protocol,
            'key' => bin2hex(communicator2::key()),
            'ip' => "127.0.0.1",
            'port' => class_exists('communicator2_server') ? communicator2_server::port() : 8090,
            'name' => "PHP-CLI_Website",
            'persistent' => true
        ];
    }
    /**
     * Puts the communicator2 settings in a site's settings file (localdata/settings.json), and takes out the old communicator's.
     */
    private static function syncSiteSettings(string $siteDir):bool{
        $file = self::path($siteDir, 'localdata', 'settings.json');
        // A site made separately (with its own config) may not have one: it gets one with just these.
        if(!is_file($file)){
            if(!is_dir(dirname($file)) && !@mkdir(dirname($file), 0755, true)){
                mklog(2, 'Failed to make ' . dirname($file) . ' for the communicator2 settings');
                return false;
            }
            $websettings = [];
        }
        else{
            $websettings = json::readFile($file, false);
        }

        $wanted = self::communicator2Settings();
        // The name the site's calls are made under (which deebee whitelists check, for one) can be changed in the file and is kept.
        $name = $websettings['communicator2']['name'] ?? null;
        if(is_string($name) && trim($name) !== ""){
            $wanted['name'] = $name;
        }

        if(($websettings['communicator2'] ?? null) === $wanted && !isset($websettings['communicator'])){
            return true;
        }

        $websettings['communicator2'] = $wanted;
        unset($websettings['communicator']);
        
        if(!json::writeFile($file, $websettings, true)){
            mklog(2, 'Failed to save the communicator2 settings into ' . $file);
            return false;
        }
        return true;
    }
    /**
     * Runs a PHP-CLI function for the website's pages (website.callFunction, only from this PC), in place of the old communicator's
     * runfunction, which ran code.
     *
     * @param string $function A function or static method, e.g. "pkgmgr::getLoadedPackages".
     * @param array $args Its arguments, in order.
     * @internal
     */
    public static function callFunction(mixed $function, mixed $args=[]):mixed{
        if(!is_string($function) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(::[A-Za-z_][A-Za-z0-9_]*)?$/', $function) !== 1 || !is_array($args)){
            throw new InvalidArgumentException("website.callFunction needs a function name and a list of arguments");
        }
        if(!is_callable($function)){
            throw new RuntimeException($function . " isn't there, is its package installed?");
        }
        return call_user_func_array($function, array_values($args));
    }
    //Queries
    /**
     * Gets the sites' settings (not whether they are running).
     *
     * @return array Site id => site settings.
     */
    public static function listSites():array|false{
        $sites = settings::read('sites');
        return is_array($sites) ? $sites : [];
    }
    public static function numberOfSites():int|false{
        return count(self::listSites());
    }
    //communicator2_server
    /**
     * The hoster's jobs in communicator2_server.
     * @internal
     */
    public static function communicator2Tasks():array{
        return [
            ['type' => "startup", 'call' => fn() => self::hoster_startAutostarts()],
            ['type' => "repeat", 'interval' => 5, 'call' => fn() => self::hoster_checkStuff()],
            ['type' => "shutdown", 'call' => fn() => self::hoster_run("exit", [], [])],
        ];
    }
    /**
     * The calls the website package answers, as website.<name>, only from this PC.
     * @internal
     */
    public static function communicator2Handlers():array{
        return [
            'hosterRun' => ['call' => fn(mixed $action, mixed $sites=[], mixed $servers=[]) => self::hoster_run($action, $sites, $servers), 'localOnly' => true],
            'callFunction' => ['call' => fn(mixed $function, mixed $args=[]) => self::callFunction($function, $args), 'localOnly' => true],
        ];
    }
    //Website helpers
    public static function listFiles(string $dir):?array{
        if(!is_dir($dir)){
            return null;
        }

        $files = scandir($dir);
        if(!is_array($files)){
            return null;
        }

        $knownFiles = [];
        foreach($files as $name){
            if($name === '.' || $name === '..'){
                continue;
            }
            $file = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $name;
            $isDir = is_dir($file);
            $knownFiles[] = [
                'isDir' => $isDir,
                'path' => $file,
                'modified' => @filemtime($file),
                'size' => files::formatBytes(($isDir ? 0 : (int) @filesize($file))),
                'isBinary' => ($isDir ? false : self::listFiles_isBinary($file))
            ];
        }

        return $knownFiles;
    }
    //Private functions
    private static function listFiles_isBinary(string $file):bool{
        $fh = @fopen($file, 'rb');
        if($fh === false){
            return true;
        }
        $chunk = (string) fread($fh, 1024);
        fclose($fh);

        return str_contains($chunk, "\0");
    }
    private static function path(string ...$parts):string{
        return implode(DIRECTORY_SEPARATOR, $parts);
    }
    /**
     * Copies the built in site files into a site folder.
     *
     * @param string $webDir The site folder.
     * @param string|null $filesDir Where the files from webfiles-files go, by default website/files in the site folder.
     * @param boolean $update Replace the website and localfiles folders and keep localdata (the site's settings and headers).
     */
    private static function copyFiles(string $webDir, ?string $filesDir=null, bool $update=false):bool{
        $folders = [
            "webfiles"       => self::path($webDir, "website"),
            "webfiles-local" => self::path($webDir, "localfiles"),
            "webfiles-data"  => self::path($webDir, "localdata"),
            "webfiles-files" => is_string($filesDir) ? $filesDir : self::path($webDir, "website", "files")
        ];

        foreach($folders as $folderName => $dest){
            if($update && $folderName === "webfiles-data"){
                continue;
            }

            // The files folder is inside the website folder by default, so cleaning the website folder also cleans it.
            if($update && ($folderName === "webfiles" || $folderName === "webfiles-local") && is_dir($dest)){
                if(!files::deleteFolder($dest)){
                    mklog(2, "Failed to clean " . $dest . " before updating it");
                }
            }

            if(!self::copyFolder(self::path(__DIR__, 'files', $folderName), $dest)){
                return false;
            }
        }

        if($update){
            self::addNewNavButtons($webDir);
        }

        return true;
    }
    /**
     * Updates keep the site's own navbars, so buttons added to the built in navbars in a newer version are added to them here.
     * Each button is only offered once (remembered in localdata/navButtonsOffered.json), so one you remove stays removed.
     * Navbars the site doesn't have yet are copied in whole.
     */
    private static function addNewNavButtons(string $webDir):void{
        $defaultsDir = self::path(__DIR__, 'files', 'webfiles-data', 'headers');
        $headersDir = self::path($webDir, 'localdata', 'headers');
        $offeredFile = self::path($webDir, 'localdata', 'navButtonsOffered.json');
        $offered = is_file($offeredFile) ? json::readFile($offeredFile, false) : [];
        if(!is_array($offered)){
            $offered = [];
        }
        $buttonKey = fn(array $button) => is_string($button['link'] ?? null) ? $button['link'] : "name:" . (string) ($button['name'] ?? "");

        foreach(glob(self::path($defaultsDir, "*.json")) ?: [] as $defaultFile){
            $headerId = basename($defaultFile, ".json");
            $default = json::readFile($defaultFile, false);
            if(!is_array($default) || !is_array($default['buttons'] ?? null)){
                continue;
            }
            $defaultKeys = array_map($buttonKey, array_filter($default['buttons'], 'is_array'));
            $localFile = self::path($headersDir, basename($defaultFile));

            if(!is_file($localFile)){
                if(files::ensureFolder($headersDir) && @copy($defaultFile, $localFile)){
                    $offered[$headerId] = array_values(array_unique(array_merge($offered[$headerId] ?? [], $defaultKeys)));
                }
                continue;
            }

            $local = json::readFile($localFile, false);
            if(!is_array($local) || !is_array($local['buttons'] ?? null) || !array_is_list($local['buttons'])){
                continue;
            }
            $have = array_map($buttonKey, array_filter($local['buttons'], 'is_array'));
            $added = [];
            foreach($default['buttons'] as $button){
                if(!is_array($button)){
                    continue;
                }
                $key = $buttonKey($button);
                if(in_array($key, $offered[$headerId] ?? [], true)){
                    continue;
                }
                $offered[$headerId][] = $key;
                if(!in_array($key, $have, true)){
                    $local['buttons'][] = $button;
                    $added[] = (string) ($button['name'] ?? $key);
                }
            }
            if($added !== []){
                if(json::writeFile($localFile, $local, true)){
                    mklog(1, "Added " . implode(", ", $added) . " to the " . $headerId . " navbar");
                }
                else{
                    mklog(2, "Failed to add new buttons to the " . $headerId . " navbar");
                }
            }
        }

        if(!json::writeFile($offeredFile, $offered, true)){
            mklog(2, "Failed to save " . $offeredFile);
        }
    }
    /**
     * Copies everything in a folder into another folder, making it if needed. Files already there are replaced.
     */
    private static function copyFolder(string $source, string $dest):bool{
        if(!is_dir($source)){
            mklog(2, 'The site files folder ' . $source . ' is missing');
            return false;
        }
        if(!files::ensureFolder($dest)){
            mklog(2, 'Failed to create folder ' . $dest);
            return false;
        }

        $success = true;
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach($items as $item){
            $target = $dest . DIRECTORY_SEPARATOR . $items->getSubPathname();
            if($item->isDir()){
                if(!files::ensureFolder($target)){
                    mklog(2, 'Failed to create folder ' . $target);
                    $success = false;
                }
                continue;
            }
            if(!@copy($item->getPathname(), $target)){
                mklog(2, 'Failed to copy ' . $items->getSubPathname() . ' to ' . $dest);
                $success = false;
            }
        }
        return $success;
    }
    /**
     * The site's localfiles/global.php is given the location of its settings file, as Apache runs it from a different folder to PHP-CLI.
     */
    private static function setSettingsFileLocation(string $siteDir):bool{
        $settingsFile = self::path($siteDir, 'localdata', 'settings.json');
        if(!txtrw::replaceLineBeginingWith(self::path($siteDir, 'localfiles', 'global.php'), '$settingsFile = ', '$settingsFile = ' . var_export($settingsFile, true) . ';')){
            mklog(2, 'Failed to save settings file location to website config');
            return false;
        }
        return true;
    }
    /**
     * On Windows Apache loads PHP with PHP-CLI's php.ini, where a relative extension_dir would be relative to Apache's folder instead of PHP's.
     */
    private static function setPhpExtensionDir():bool{
        if(PHP_OS_FAMILY !== 'Windows'){
            return true;
        }

        $extensionDir = (string) ini_get('extension_dir');
        if(preg_match('#^([A-Za-z]:[\\\\/]|\\\\\\\\)#', $extensionDir) === 1 && is_dir($extensionDir)){
            return true;
        }

        $absolute = dirname(PHP_BINARY) . '\\ext';
        if(!inimgmt::setIniSettings(['extension_dir' => '"' . $absolute . '"'])){
            mklog(2, 'Failed to set extension_dir in php.ini to ' . $absolute . ', the website may not be able to load PHP extensions');
            return false;
        }
        return true;
    }
    /**
     * Older versions could add mysql servers to a site, which are no longer supported.
     */
    private static function removeMysqlServers():void{
        foreach(self::listSites() as $siteId => $siteData){
            if(!isset($siteData['servers']) || !is_array($siteData['servers'])){
                continue;
            }
            $servers = array_values(array_filter($siteData['servers'], fn($server) => ($server['type'] ?? '') !== 'mysql'));
            if(count($servers) !== count($siteData['servers'])){
                $siteData['servers'] = $servers;
                if(settings::set('sites/' . $siteId, $siteData, true)){
                    mklog(1, 'Removed the mysql servers from site ' . $siteId . ', mysql is no longer supported');
                }
            }
        }
    }
}
