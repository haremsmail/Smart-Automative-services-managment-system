<?php

/*
| 💾 پاشەکەوت (Backup)
|   BACKUP_KEEP     ← چەند پاشەکەوت بمێنێتەوە (کۆنەکان دەسڕێنەوە)
|   BACKUP_COPY_TO  ← کۆپییەک بۆ شوێنێکی تر، وەک D:\AutoMaster-Backups یان فۆڵدەری Google Drive
*/
return [
    'keep' => (int) env('BACKUP_KEEP', 14),
    'copy_to' => env('BACKUP_COPY_TO', ''),
];
