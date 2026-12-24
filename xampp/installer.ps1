param([switch]$Retirer)

$ErrorActionPreference = 'Stop'
$domaine = 'mediconnect.com'
$autorite = 'Autorite locale MediConnect'
$xampp = 'C:\xampp'
$hotes = "$env:SystemRoot\System32\drivers\etc\hosts"
$projet = (Split-Path $PSScriptRoot).Replace('\', '/')
$certificats = "$xampp\apache\conf\mediconnect"
$site = "$xampp\apache\conf\extra\mediconnect.conf"
$principal = "$xampp\apache\conf\httpd.conf"
$php = "$xampp\php\php.ini"
$octets = [Text.Encoding]::GetEncoding(28591)

$identite = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
if (-not $identite.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    $arguments = "-NoProfile -ExecutionPolicy Bypass -File `"$PSCommandPath`""
    if ($Retirer) { $arguments += ' -Retirer' }
    try {
        Start-Process powershell.exe -Verb RunAs -ArgumentList $arguments
        Write-Host 'La suite se passe dans la fenêtre qui vient de s''ouvrir.'
    } catch {
        Write-Host 'Windows n''a pas reçu votre accord : rien n''a été changé.'
    }
    exit
}

function Set-Ligne($fichier, $ligne, [switch]$Enlever) {
    $lignes = @([IO.File]::ReadAllText($fichier, $octets).TrimEnd() -split '\r?\n' | Where-Object { $_ -ne $ligne })
    if (-not $Enlever) { $lignes += $ligne }
    [IO.File]::WriteAllText($fichier, ($lignes -join "`r`n") + "`r`n", $octets)
}

function Invoke-OpenSsl {
    $ErrorActionPreference = 'Continue'
    & "$xampp\apache\bin\openssl.exe" @args 2>$null
    if ($LASTEXITCODE -ne 0) { throw 'le certificat n''a pas pu être créé.' }
}

function Test-Apache {
    $ErrorActionPreference = 'Continue'
    $reponse = & "$xampp\apache\bin\httpd.exe" -d "$xampp\apache" -t 2>&1 | Out-String
    if ($LASTEXITCODE -ne 0) { throw "Apache refuse ce réglage. $reponse" }
}

function Test-Certificat {
    if (-not (Test-Path "$certificats\autorite.crt") -or -not (Test-Path "$certificats\site.crt")) { return $false }
    $actuel = New-Object Security.Cryptography.X509Certificates.X509Certificate2 "$certificats\site.crt"
    return $actuel.NotAfter -gt (Get-Date).AddDays(1)
}

function New-Certificat {
    $atelier = "$env:TEMP\$([guid]::NewGuid())"
    $serie = "0x$([guid]::NewGuid().ToString('N'))"
    New-Item -ItemType Directory -Force -Path $atelier, $certificats | Out-Null
    try {
        [IO.File]::WriteAllText("$atelier\modele.cnf", @"
[req]
distinguished_name = nom
[nom]
[autorite]
basicConstraints = critical,CA:TRUE,pathlen:0
keyUsage = critical,keyCertSign
subjectKeyIdentifier = hash
[site]
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = DNS:$domaine
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid
"@)
        Invoke-OpenSsl req -x509 -config "$atelier\modele.cnf" -extensions autorite -subj "/CN=$autorite" -newkey rsa:2048 -nodes -days 365 -keyout "$atelier\autorite.key" -out "$certificats\autorite.crt"
        Invoke-OpenSsl req -config "$atelier\modele.cnf" -subj "/CN=$domaine" -newkey rsa:2048 -nodes -keyout "$certificats\site.key" -out "$atelier\demande.pem"
        Invoke-OpenSsl x509 -req -in "$atelier\demande.pem" -extfile "$atelier\modele.cnf" -extensions site -CA "$certificats\autorite.crt" -CAkey "$atelier\autorite.key" -set_serial $serie -days 365 -out "$certificats\site.crt"
    } finally {
        Remove-Item $atelier -Recurse -Force
    }
}

function Remove-Confiance {
    Get-ChildItem Cert:\LocalMachine\Root | Where-Object Subject -eq "CN=$autorite" | Remove-Item
}

$avant = @{}
try {
    if (-not (Test-Path $principal)) { throw "XAMPP n'est pas installé dans $xampp." }
    foreach ($fichier in $hotes, $principal, $php) { $avant[$fichier] = [IO.File]::ReadAllBytes($fichier) }

    if ($Retirer) {
        Set-Ligne $principal 'Include conf/extra/mediconnect.conf' -Enlever
        Set-Ligne $hotes "127.0.0.1 $domaine" -Enlever
        Remove-Confiance
        Remove-Item $site, $certificats -Recurse -Force -ErrorAction SilentlyContinue
        Write-Host "L'adresse https://$domaine est retirée de ce PC."
    } else {
        if (-not (Test-Certificat)) { New-Certificat }
        [IO.File]::WriteAllText($site, @"
<If "%{HTTP_HOST} == '$domaine' && %{HTTPS} != 'on'">
    Redirect permanent / https://$domaine/
</If>

<VirtualHost *:443>
    ServerName $domaine
    ServerSignature Off
    DocumentRoot "$projet/public"
    AliasMatch "^/(phpmyadmin|licenses|webalizer|icons|error|cgi-bin)(.*)" "$projet/public/`$1`$2"
    SetEnv DEFAULT_URI "https://$domaine"
    Header unset X-Powered-By

    SSLEngine on
    SSLCertificateFile "conf/mediconnect/site.crt"
    SSLCertificateKeyFile "conf/mediconnect/site.key"

    <LocationMatch "^/server-(status|info)">
        SetHandler none
    </LocationMatch>

    <Directory "$projet/public">
        AllowOverride None
        Require local
        FallbackResource /index.php
    </Directory>
</VirtualHost>

"@)
        Set-Ligne $principal 'Include conf/extra/mediconnect.conf'
        $reglages = [IO.File]::ReadAllText($php, $octets) -replace '(?m)^;(extension=intl)\b', '$1'
        [IO.File]::WriteAllText($php, $reglages, $octets)
        Test-Apache

        Set-Ligne $hotes "127.0.0.1 $domaine"
        Remove-Confiance
        Import-Certificate -FilePath "$certificats\autorite.crt" -CertStoreLocation Cert:\LocalMachine\Root | Out-Null
        Write-Host "L'adresse https://$domaine est prête sur ce PC." -ForegroundColor Green
    }
    Write-Host 'Dans la fenêtre de XAMPP, à côté d''Apache : cliquez sur Stop, puis sur Start.'
    Write-Host 'Fermez aussi toutes les fenêtres de votre navigateur, puis rouvrez-le.'
} catch {
    $erreur = $_.Exception.Message
    foreach ($fichier in @($avant.Keys)) { [IO.File]::WriteAllBytes($fichier, $avant[$fichier]) }
    Write-Host "Rien n'a été changé : $erreur" -ForegroundColor Red
}
Read-Host 'Appuyez sur Entrée pour fermer cette fenêtre' | Out-Null
