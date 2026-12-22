# website
This is a package for PHP-CLI that implements a website into the program, hosted by apachemgr on Windows or Linux.

The website runs on an apachemgr server and talks to PHP-CLI through communicator2, so communicator2_server must be running.
The hoster (the part that starts and stops a site's servers) runs inside communicator2_server.
A site's pages reach it with the settings in the site's localdata/settings.json under communicator2 (where communicator2's protocol.php is, the key and the port). They are written when the site is made, updated or started, so they follow a changed communicator2 password once the site is started again.
Pages run PHP-CLI functions with runFunctionWithArgs(function, args) (or several at once with runFunctionsWithArgs), which uses the website.callFunction call, only allowed from this PC, and packages' calls with customAction(package, action, args), which is the call package.action.

## Commands
- **website create**: creates the default site in the "mywebsite" folder, asking for its password.
- **website list**: lists the sites.
- **website start [site id]** / **website stop [site id]**: starts or stops a site.
- **website update [site id]**: replaces a site's files with the ones in this package, keeping its localdata (settings and headers).

## Methods
- **newSite(string|false $apacheRoot=false, string|false $directory=false, string|false $filesurl=false, string|false $filesdir=false, string|false $logsdir=false, string|false $tempdir=false, bool $communicator=false, string $name="MySite", string $password="1234"):int|false**: Creates a new website with the required files in place and an apache server for it, returns the site id on success or false on failure. $apacheRoot is the apache server's root folder (its logs and runtime files), apachemgr's default is used when false.
- **startSite(int $siteId):bool**: Tells the hoster in communicator2_server to start a site, returns true on success or false on failure.
- **stopSite(int $siteId):bool**: Tells the hoster in communicator2_server to stop a site, returns true on success or false on failure.
- **updateSite(int $siteId):bool**: Updates a website's files to the built in site files, returns true on success or false on failure.
- **removeSite(int $siteId, bool $deleteApacheServers=true):bool**: Stops and deletes a site from the settings, and by default its apache servers from apachemgr. The site's files are kept.
- **sendCommand(string $action, array $sites=[], array $servers=[]):array|false**: Sends a command to the website hoster in communicator2_server (the website.hosterRun call), returns an array with success (bool), error (string) and data (array) elements, or false on failure to connect.
- **sendCommandBool(string $command, array $sites=[], array $servers=[]):bool**: Sends a command to the website hoster, returns true on success or false on failure.
- **listSites():array**: Returns the sites' settings (not whether they are running).
- **numberOfSites():int**: Returns the number of sites.

## Hoster commands
startSite, stopSite, startServer, stopServer (a server number of -1 is the site's logs collector), getRunningServers, getStatuses and exit.
Stopping an apache server is not graceful, as the request asking for it (e.g. the website's own stop button) would otherwise hold it up.

## Linux
On Linux run PHP-CLI as a normal user: Apache started by root serves the site as www-data, which cannot write to folders made by root.
