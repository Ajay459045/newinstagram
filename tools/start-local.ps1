# Starts the local PHP site and private yt-dlp resolver on Windows.
# It reads the existing resolver token from app/config.php; it never prints it.
param(
  [int]$WebPort = 8080,
  [int]$ResolverPort = 8787
)

$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$config = Join-Path $root 'app\config.php'
$php = 'C:\xampp\php\php.exe'
$python = Join-Path $root '.local-python-env\Scripts\python.exe'
$ytdlp = Join-Path $root '.local-python-env\Scripts\yt-dlp.exe'

if (!(Test-Path $config)) { throw 'app/config.php is missing.' }
if (!(Test-Path $php)) { throw 'XAMPP PHP was not found at C:\xampp\php\php.exe.' }
if (!(Test-Path $python)) { throw 'Local Python virtual environment is missing.' }

$tokenLine = Get-Content $config | Where-Object { $_ -match "'token'\s*=>" } | Select-Object -First 1
$token = ([regex]::Match($tokenLine, "'token'\s*=>\s*'([^']+)'")).Groups[1].Value
if (!$token) { throw 'Could not read the resolver token from app/config.php.' }
$ffmpeg = & $python -c "import imageio_ffmpeg; print(imageio_ffmpeg.get_ffmpeg_exe())" 2>$null
if (!$ffmpeg -or !(Test-Path $ffmpeg)) { throw 'FFmpeg runtime is missing. Run .local-python-env\Scripts\pip.exe install imageio-ffmpeg.' }

if (!(Get-NetTCPConnection -LocalPort $ResolverPort -State Listen -ErrorAction SilentlyContinue)) {
  $env:IGD_TOKEN = $token
  $env:IGD_ALLOW_YOUTUBE = '1'
  # Download URLs must use the PC's LAN address; localhost would point back to the phone.
  $env:IGD_PUBLIC_BASE = "http://192.168.29.48:$WebPort/_r"
  $env:IGD_BIND = '127.0.0.1'
  $env:IGD_PORT = "$ResolverPort"
  $env:YTDLP = $ytdlp
  $env:FFMPEG = $ffmpeg
  Start-Process -FilePath $python -ArgumentList 'vps/resolver.py' -WorkingDirectory $root -WindowStyle Hidden
}

if (!(Get-NetTCPConnection -LocalPort $WebPort -State Listen -ErrorAction SilentlyContinue)) {
  $env:IGD_LOCAL_DEV = '1'
  $router = Join-Path $root '.local-router.php'
  # Bind on the LAN too, so a physical Expo Go device can reach the PHP API.
  Start-Process -FilePath $php -ArgumentList '-S', "0.0.0.0:$WebPort", $router -WorkingDirectory $root -WindowStyle Hidden
}

Start-Sleep -Seconds 2
Invoke-WebRequest "http://localhost:$WebPort/" -UseBasicParsing | Out-Null
Invoke-RestMethod "http://127.0.0.1:$ResolverPort/health" | ConvertTo-Json -Compress
