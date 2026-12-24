param([switch]$Watch)

$ErrorActionPreference = 'SilentlyContinue'
$candidates = @(
  'C:\Program Files\Git\cmd\git.exe',
  'C:\Program Files\Git\bin\git.exe',
  "$env:LOCALAPPDATA\Programs\WorkBuddy\versions\5.13.2\resources\vendor\PortableGit\mingw64\bin\git.exe"
)
foreach ($g in $candidates) {
  if (Test-Path -LiteralPath $g) { $env:PATH = (Split-Path -Parent $g) + ';' + $env:PATH; break }
}
$Root = Split-Path -Parent $MyInvocation.MyCommand.Path
$WorkDir = Join-Path $Root '.workbuddy'
$LogFile = Join-Path $WorkDir 'github-sync.log'
$PidFile = Join-Path $WorkDir 'github-sync.pid'
if (-not (Test-Path -LiteralPath $WorkDir)) { New-Item -ItemType Directory -Force -Path $WorkDir | Out-Null }

function Log([string]$msg) {
  $line = '[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $msg
  Add-Content -LiteralPath $LogFile -Value $line -Encoding UTF8
}

function Get-Pending {
  $s = & git -C $Root status --porcelain
  if ($s) { return $true }
  $branch = & git -C $Root rev-parse --abbrev-ref HEAD
  if (-not $branch) { return $false }
  $up = & git -C $Root rev-parse --verify --quiet ('origin/' + $branch)
  if ($LASTEXITCODE -eq 0) {
    $ahead = & git -C $Root rev-list --count ('origin/' + $branch + '..HEAD')
    if ([int]$ahead -gt 0) { return $true }
  }
  return $false
}

function Do-Sync {
  & git -C $Root add -A
  & git -C $Root diff --cached --quiet
  if ($LASTEXITCODE -ne 0) {
    $msg = 'auto: ' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
    $cout = & git -C $Root commit -m $msg 2>&1
    if ($LASTEXITCODE -ne 0) { Log ('commit failed: ' + ($cout -join ' ')); return $false }
    Log ('committed ' + $msg)
  }
  $out = & git -C $Root push origin HEAD 2>&1
  if ($LASTEXITCODE -eq 0) { Log 'push ok'; return $true }
  Log ('push failed: ' + ($out -join ' '))
  return $false
}

if (-not $Watch) {
  Log 'manual sync start'
  $ok = Do-Sync
  Log ('manual sync ' + $(if ($ok) { 'done' } else { 'FAILED' }))
  exit $(if ($ok) { 0 } else { 1 })
}

$existing = Get-Content -LiteralPath $PidFile -ErrorAction SilentlyContinue
if ($existing) {
  try {
    $old = Get-Process -Id ([int]$existing) -ErrorAction Stop
    if ($old.ProcessName -match 'powershell|pwsh') { Log 'watcher already running'; exit 0 }
  } catch { }
}
Set-Content -LiteralPath $PidFile -Value $PID -Encoding ASCII
Log ('watcher started pid=' + $PID)

try {
  while (Test-Path -LiteralPath $PidFile) {
    if (Get-Pending) {
      Start-Sleep -Seconds 3
      if (Get-Pending) {
        if (-not (Do-Sync)) { Start-Sleep -Seconds 30 }
      }
    }
    Start-Sleep -Seconds 2
  }
} finally {
  $cur = Get-Content -LiteralPath $PidFile -ErrorAction SilentlyContinue
  if ("$cur" -eq "$PID") { Remove-Item -LiteralPath $PidFile -Force -ErrorAction SilentlyContinue }
  Log 'watcher stopped'
}
