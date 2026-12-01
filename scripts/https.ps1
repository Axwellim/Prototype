param(
    [ValidateSet('Instalar','Iniciar','Detener')][string]$Accion = 'Iniciar',
    [string]$Direccion
)
$ErrorActionPreference = 'Stop'
$workspace = Split-Path $PSScriptRoot -Parent
$privateDir = Join-Path $workspace '.tools\https'
$apache = 'C:\xampp\apache\bin\httpd.exe'
$openssl = 'C:\xampp\apache\bin\openssl.exe'
$env:OPENSSL_CONF = 'C:\xampp\apache\conf\openssl.cnf'
$configuration = Join-Path $privateDir 'httpd.conf'
$pidFile = Join-Path $privateDir 'httpd.pid'
function Run-OpenSSL([string[]]$Arguments) {
    $ErrorActionPreference = 'Continue'
    $result = & $openssl @Arguments 2>&1
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo generar o comprobar el certificado.' }
}
if ($Accion -eq 'Detener') {
    if (Test-Path $pidFile) {
        $serverId = [int](Get-Content -LiteralPath $pidFile -Raw).Trim()
        $serverProcess = Get-CimInstance Win32_Process -Filter "ProcessId=$serverId"
        if ($serverProcess) {
            if ($serverProcess.ExecutablePath -ne $apache -or !$serverProcess.CommandLine.Contains($configuration)) { throw 'El PID pertenece a otro proceso; no se detuvo.' }
            $children = Get-CimInstance Win32_Process -Filter "ParentProcessId=$serverId" | Where-Object { $_.ExecutablePath -eq $apache }
            foreach ($child in $children) { Stop-Process -Id $child.ProcessId -ErrorAction SilentlyContinue }
            Stop-Process -Id $serverId -ErrorAction SilentlyContinue
        }
        Remove-Item -LiteralPath $pidFile -Force
        Write-Output 'Servidor HTTPS detenido.'
    }
    exit
}
if ($Accion -eq 'Instalar') {
    if (Test-Path $pidFile) { throw 'Detén primero HTTPS con -Accion Detener antes de renovar su configuración.' }
    if (!$Direccion) {
        $network = Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway -and $_.IPv4Address } | Select-Object -First 1
        if (!$network) { throw 'Indica la IP local con -Direccion.' }
        $Direccion = $network.IPv4Address[0].IPAddress
    }
    $parsed = [System.Net.IPAddress]::Parse($Direccion)
    if ($parsed.AddressFamily -ne [System.Net.Sockets.AddressFamily]::InterNetwork) { throw 'Utiliza una dirección IPv4.' }
    New-Item -ItemType Directory -Path $privateDir -Force | Out-Null
    $owner = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    & icacls.exe $privateDir /inheritance:r /grant:r "*${owner}:(OI)(CI)F" '*S-1-5-18:(OI)(CI)F' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'No se pudieron proteger las claves privadas.' }
    $caKey = Join-Path $privateDir 'ca.key'
    $caCert = Join-Path $privateDir 'ca.crt'
    if (!(Test-Path $caKey) -and !(Test-Path $caCert)) {
        Run-OpenSSL @('req','-x509','-newkey','rsa:3072','-nodes','-sha256','-days','3650','-keyout',$caKey,'-out',$caCert,
            '-subj','/CN=Gestion Documental Prototype - CA local',
            '-addext','basicConstraints=critical,CA:TRUE,pathlen:0','-addext','keyUsage=critical,keyCertSign,cRLSign')
    }
    if (!(Test-Path $caKey) -or !(Test-Path $caCert)) { throw 'Falta parte de la autoridad local; conserva y recupera sus claves antes de continuar.' }
    $extensions = Join-Path $privateDir 'server.ext'
    @"
basicConstraints=critical,CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=DNS:localhost,IP:127.0.0.1,IP:$Direccion
authorityKeyIdentifier=keyid,issuer
subjectKeyIdentifier=hash
"@ | Set-Content -LiteralPath $extensions -Encoding ascii
Run-OpenSSL @('req','-new','-newkey','rsa:2048','-nodes','-keyout',"$privateDir\server.key",'-out',"$privateDir\server.csr",'-subj','/CN=localhost')
    Run-OpenSSL @('x509','-req','-in',"$privateDir\server.csr",'-CA',$caCert,'-CAkey',$caKey,'-CAcreateserial','-out',"$privateDir\server.crt",'-days','365','-sha256','-extfile',$extensions)
    Run-OpenSSL @('verify','-CAfile',$caCert,'-verify_ip',$Direccion,"$privateDir\server.crt")
    $publicCertificate = Join-Path $workspace 'laravel\public\certificado-local.cer'
    Run-OpenSSL @('x509','-in',$caCert,'-outform','DER','-out',$publicCertificate)
    Import-Certificate -FilePath $publicCertificate -CertStoreLocation Cert:\CurrentUser\Root | Out-Null
    $paths = $privateDir.Replace('\','/')
    @"
ServerRoot "C:/xampp/apache"
ServerName localhost
Listen 80 http
Listen 443 https
PidFile "$paths/httpd.pid"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule headers_module modules/mod_headers.so
LoadModule alias_module modules/mod_alias.so
LoadModule proxy_module modules/mod_proxy.so
LoadModule proxy_http_module modules/mod_proxy_http.so
LoadModule socache_shmcb_module modules/mod_socache_shmcb.so
LoadModule ssl_module modules/mod_ssl.so
ServerTokens Prod
ServerSignature Off
ErrorLog "$paths/error.log"
LogLevel warn
SSLSessionCache "shmcb:$paths/ssl-cache(512000)"
SSLSessionCacheTimeout 300
<VirtualHost *:80>
    ServerName $Direccion
    Redirect permanent / https://$Direccion/
</VirtualHost>
<VirtualHost *:443>
    ServerName localhost
    ServerAlias $Direccion 127.0.0.1
    SSLEngine on
    SSLProtocol -all +TLSv1.2 +TLSv1.3
    SSLCipherSuite HIGH:!aNULL:!MD5:!3DES:!RC4
    SSLCertificateFile "$paths/server.crt"
    SSLCertificateKeyFile "$paths/server.key"
    ProxyRequests Off
    ProxyPreserveHost On
    ProxyTimeout 180
    RequestHeader unset Forwarded
    RequestHeader unset X-Forwarded-Host
    RequestHeader unset X-Forwarded-For
    RequestHeader set X-Forwarded-Proto "https"
    RequestHeader set X-Forwarded-Port "443"
    ProxyPass / http://127.0.0.1:8000/ connectiontimeout=5 timeout=180
    ProxyPassReverse / http://127.0.0.1:8000/
</VirtualHost>
"@ | Set-Content -LiteralPath $configuration -Encoding ascii
    $Direccion | Set-Content -LiteralPath (Join-Path $privateDir 'direccion.txt') -Encoding ascii
    & $apache -t -f $configuration
    if ($LASTEXITCODE -ne 0) { throw 'La configuración HTTPS no es válida.' }
    $envFile = Join-Path $workspace 'laravel\.env'
    $envContent = [System.IO.File]::ReadAllText($envFile)
    if ($envContent -match '(?m)^APP_URL=') {
        $envContent = [regex]::Replace($envContent,'(?m)^APP_URL=[^\r\n]*',"APP_URL=https://$Direccion")
    } else { $envContent += "`r`nAPP_URL=https://$Direccion`r`n" }
    [System.IO.File]::WriteAllText($envFile,$envContent,(New-Object System.Text.UTF8Encoding($false)))
    & (Join-Path $PSScriptRoot 'php.cmd') (Join-Path $workspace 'laravel\artisan') config:clear
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo actualizar la configuración de Laravel.' }
    Write-Output "Certificado local instalado en este usuario de Windows. Dirección: https://$Direccion"
    Write-Output "En Android instala como certificado CA el archivo: http://${Direccion}:8000/certificado-local.cer"
    Write-Output "SHA-256 del certificado: $((Get-FileHash $publicCertificate -Algorithm SHA256).Hash)"
}
if (!(Test-Path $configuration)) { throw 'Ejecuta primero .\scripts\https.ps1 -Accion Instalar.' }
if (Test-Path $pidFile) {
    $serverId = [int](Get-Content -LiteralPath $pidFile -Raw).Trim()
    $runningServer = Get-CimInstance Win32_Process -Filter "ProcessId=$serverId"
    if ($runningServer) {
        if ($runningServer.ExecutablePath -ne $apache -or !$runningServer.CommandLine.Contains($configuration)) { throw 'El PID guardado pertenece a otro proceso; no se modificó.' }
        Write-Output 'HTTPS ya está activo.'; exit
    }
    # Tras reiniciar Windows puede quedar el PID del servidor anterior.
    Remove-Item -LiteralPath $pidFile -Force
}
$listener = Get-NetTCPConnection -State Listen -LocalPort 443 -ErrorAction SilentlyContinue
if ($listener) { throw 'El puerto 443 ya está ocupado por otro servicio.' }
if (Get-NetTCPConnection -State Listen -LocalPort 80 -ErrorAction SilentlyContinue) { throw 'El puerto 80 ya está ocupado por otro servicio.' }
$httpsProcess = Start-Process -FilePath $apache -ArgumentList '-f',('"'+$configuration+'"') -WindowStyle Hidden -PassThru
Start-Sleep -Milliseconds 700
if ($httpsProcess.HasExited) { throw 'HTTPS no pudo iniciarse. Consulta .tools/https/error.log.' }
Write-Output "Servidor HTTPS iniciado (PID $($httpsProcess.Id))."
