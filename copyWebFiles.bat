rem Copies the site from mywebsite into this package's files folder, as plain folders so git shows which pages changed.
rem /mir makes each folder an exact copy, deleting files that were removed from the site.

robocopy ..\..\mywebsite\website        files\webfiles        /e /v /mir /xd files
robocopy ..\..\mywebsite\website\files  files\webfiles-files  /e /v /mir
robocopy ..\..\mywebsite\localfiles     files\webfiles-local  /e /v /mir
robocopy ..\..\mywebsite\localdata      files\webfiles-data   /e /v /mir /xf settings.json
