del files\webfiles.zip
del files\webfiles-files.zip
del files\webfiles-local.zip
del files\webfiles-data.zip

robocopy ..\..\mywebsite\website        files\webfiles        /e /v /mir /xd files
robocopy ..\..\mywebsite\website\files  files\webfiles-files  /e /v /mir
robocopy ..\..\mywebsite\localfiles     files\webfiles-local  /e /v /mir
robocopy ..\..\mywebsite\localdata      files\webfiles-data   /e /v /mir /xf settings.json

rem zipdir.php writes forward slashes, Compress-Archive writes backslashes which break the zips on Linux
php ..\..\zipdir.php files\webfiles        files\webfiles.zip
php ..\..\zipdir.php files\webfiles-files  files\webfiles-files.zip
php ..\..\zipdir.php files\webfiles-local  files\webfiles-local.zip
php ..\..\zipdir.php files\webfiles-data   files\webfiles-data.zip

rmdir files\webfiles        /s /q
rmdir files\webfiles-files  /s /q
rmdir files\webfiles-local  /s /q
rmdir files\webfiles-data   /s /q
