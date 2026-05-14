# Claude Code notification hook — fires a native Windows 10/11 toast.
#
# Triggered from .claude/settings.local.json on the "Notification" event.
# Uses Windows Runtime APIs directly so no third-party PowerShell module is
# required. Borrows the system PowerShell shortcut's AUMID so the toast has a
# registered app identity (toasts from unregistered AUMIDs are silently dropped
# by Windows). If you'd prefer a Claude-specific icon, register a custom AUMID
# in HKCU:\Software\Classes\AppUserModelId\... and swap it in below.

[void][Windows.UI.Notifications.ToastNotificationManager, Windows.UI.Notifications, ContentType=WindowsRuntime]
[void][Windows.UI.Notifications.ToastNotification, Windows.UI.Notifications, ContentType=WindowsRuntime]
[void][Windows.Data.Xml.Dom.XmlDocument, Windows.Data.Xml.Dom.XmlDocument, ContentType=WindowsRuntime]

$xml = New-Object Windows.Data.Xml.Dom.XmlDocument
$xml.LoadXml('<toast><visual><binding template="ToastGeneric"><text>Claude Code</text><text>Claude Code needs your attention</text></binding></visual></toast>')

$aumid = '{1AC14E77-02E7-4E5D-B744-2EB1AE5198B7}\WindowsPowerShell\v1.0\powershell.exe'
$toast = [Windows.UI.Notifications.ToastNotification]::new($xml)
[Windows.UI.Notifications.ToastNotificationManager]::CreateToastNotifier($aumid).Show($toast)
