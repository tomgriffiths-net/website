del files\webfiles.zip
del files\webfiles-files.zip
del files\webfiles-local.zip
del files\webfiles-data.zip

robocopy ..\..\mywebsite\website        files\webfiles        /e /v /mir /xd files
robocopy ..\..\mywebsite\website\files  files\webfiles-files  /e /v /mir
robocopy ..\..\mywebsite\localfiles     files\webfiles-local  /e /v /mir
robocopy ..\..\mywebsite\localdata      files\webfiles-data   /e /v /mir /xf settings.json

timeout 1

powershell -command "$ProgressPreference = 'SilentlyContinue'; Compress-Archive files\webfiles\*       .\files\webfiles.zip"
powershell -command "$ProgressPreference = 'SilentlyContinue'; Compress-Archive files\webfiles-files\* .\files\webfiles-files.zip"
powershell -command "$ProgressPreference = 'SilentlyContinue'; Compress-Archive files\webfiles-local\* .\files\webfiles-local.zip"
powershell -command "$ProgressPreference = 'SilentlyContinue'; Compress-Archive files\webfiles-data\*  .\files\webfiles-data.zip"

timeout 1

rmdir files\webfiles        /s /q
rmdir files\webfiles-files  /s /q
rmdir files\webfiles-local  /s /q
rmdir files\webfiles-data   /s /q