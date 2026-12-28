param([string]$OutputPath)
$ErrorActionPreference='Stop'
$directory=Split-Path -Parent $OutputPath
[System.IO.Directory]::CreateDirectory($directory) | Out-Null
$acl=New-Object System.Security.AccessControl.DirectorySecurity
$acl.SetAccessRuleProtection($true,$false)
$owner=[System.Security.Principal.WindowsIdentity]::GetCurrent().User
$acl.SetOwner($owner)
$acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($owner,'FullControl','ContainerInherit,ObjectInherit','None','Allow')))
Set-Acl -LiteralPath $directory -AclObject $acl
$items=@();if(Test-Path -LiteralPath $OutputPath){$items=@(Get-Content -LiteralPath $OutputPath -Raw | ConvertFrom-Json)}
$incoming=[Console]::In.ReadToEnd() | ConvertFrom-Json
foreach($item in $incoming){$secure=ConvertTo-SecureString $item.password -AsPlainText -Force;$items+= [pscustomobject]@{username=$item.username;expires_at=$item.expires_at;protected_password=ConvertFrom-SecureString $secure};$item.password=$null}
$items | ConvertTo-Json | Set-Content -LiteralPath $OutputPath -Encoding UTF8
