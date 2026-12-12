<?php
$skipAuth = true;
require '../../localfiles/global.php';

// After this many wrong passwords from one address within LOGIN_WINDOW seconds, it can't log in for LOGIN_LOCK seconds.
const LOGIN_MAX_FAILURES = 5;
const LOGIN_WINDOW = 900;
const LOGIN_LOCK = 900;

if(isset($_POST["submit"])){
    $pwd = (string) ($_POST["pwd"] ?? "");
    $ip = $_SERVER['REMOTE_ADDR'] ?? "unknown";

    // While locked out the password isn't even checked.
    if(loginLockedSeconds() > 0){
        html::loadurl("/login/?error=locked");
    }

    if(empty($pwd)){
        html::loadurl("/login/?error=emptyinput");
    }

    if(!isset($globalSettings['password'])){
        html::loadurl("/login/?error=server");
    }

    if(password_verify($pwd, $globalSettings['password'])){
        loginAttempts(fn($record) => null);
        // A new session id on login, so an id someone else knew from before can't be used to get in.
        session_regenerate_id(true);
        $_SESSION["useruid"] = 'admin';
        mklog(1, "Logged in from " . $ip);
        html::loadurl('/');
    }

    // Slows down guessing, then counts the failure.
    sleep(1);
    $record = loginAttempts(function(array $record):array{
        $record['failures'] = array_values(array_filter($record['failures'], fn($time) => time() - $time < LOGIN_WINDOW));
        $record['failures'][] = time();
        if(count($record['failures']) >= LOGIN_MAX_FAILURES){
            $record['failures'] = [];
            $record['lockedUntil'] = time() + LOGIN_LOCK;
        }
        return $record;
    });

    if($record['lockedUntil'] > time()){
        mklog(2, "Too many wrong passwords from " . $ip . ", it can't log in for " . round(LOGIN_LOCK / 60) . " minutes");
        html::loadurl("/login/?error=locked");
    }
    mklog(2, "Wrong password from " . $ip);
    html::loadurl('/login/?error=wrongpassword');
}

/**
 * Reads and optionally changes this address's failed login record: ['failures' => [times], 'lockedUntil' => time].
 * The records are kept in login-attempts.json in the site's temp folder, locked while they are changed so two logins at once can't both miss a failure.
 *
 * @param callable|null $change Given the record, returns the changed record, or null to forget it.
 * @return array The record, after any change.
 */
function loginAttempts(?callable $change=null):array{
    global $globalSettings;
    $empty = ['failures' => [], 'lockedUntil' => 0];

    $dir = (string) ($globalSettings['tempdir'] ?? sys_get_temp_dir());
    if(!is_dir($dir)){
        @mkdir($dir, 0777, true);
    }
    $fp = @fopen(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'login-attempts.json', 'c+');
    if($fp === false){
        return $empty;
    }
    flock($fp, LOCK_EX);

    $all = json_decode((string) stream_get_contents($fp), true);
    if(!is_array($all)){
        $all = [];
    }
    // Records nothing has happened to for a while aren't needed any more.
    foreach($all as $address => $old){
        if(!is_array($old) || time() - ($old['last'] ?? 0) > max(LOGIN_WINDOW, LOGIN_LOCK)){
            unset($all[$address]);
        }
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? "unknown";
    $record = array_replace($empty, is_array($all[$ip] ?? null) ? $all[$ip] : []);
    if($change !== null){
        $record = $change($record);
        if($record === null){
            unset($all[$ip]);
            $record = $empty;
        }
        else{
            $record['last'] = time();
            $all[$ip] = $record;
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($all));
        fflush($fp);
    }

    flock($fp, LOCK_UN);
    fclose($fp);
    return $record;
}
function loginLockedSeconds():int{
    return max(0, loginAttempts()['lockedUntil'] - time());
}


html::fullhead("login","Login");
echo '
    <center>
        <h4>&nbsp;</h4>
        <h2>Log In</h2>
        <form method="post">
            <div class="container-sm mb-3" style="max-width:400px;">
                <input class="form-control" type="password" name="pwd" placeholder="Password">
                <button class="btn btn-success mt-2" type="submit" name="submit" onclick="this.innerHTML=\'Logging in...\'">Log In</button>
            </div>
        </form>
';
if(is_string($useruid)){
    echo "You are already logged in.";
}
if(isset($_GET["error"])){
    if($_GET["error"] == "emptyinput"){
        echo "Please fill in all feilds.";
    }
    else if($_GET["error"] == "wrongpassword"){
        echo "Incorrect password.";
    }
    else if($_GET["error"] == "server"){
        echo "Server error.";
    }
    else if($_GET["error"] == "locked"){
        $locked = loginLockedSeconds();
        echo $locked > 0 ? "Too many wrong passwords, try again in " . max(1, (int) ceil($locked / 60)) . " minute" . (ceil($locked / 60) > 1 ? "s" : "") . "." : "Too many wrong passwords, you can try again now.";
    }
}
echo '
    </center>
';
html::fullend();