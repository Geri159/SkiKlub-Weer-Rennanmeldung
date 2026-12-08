# update-rennanmeldung.ps1
# Bringt den aktuellen Stand aus dem Repository auf die Test-VM:
#   1. git pull (nur Fast-Forward)
#   2. Tests ausfuehren (falls PHP am Laptop installiert ist)
#   3. Dateien per scp auf den Server kopieren
#   4. Rechte auf dem Server richtigstellen (fragt einmal nach dem sudo-Passwort)
#
# Aufruf im Projektordner (PowerShell):
#   .\tools\update-rennanmeldung.ps1
#   .\tools\update-rennanmeldung.ps1 -Composer        # zusaetzlich composer install auf dem Server
#   .\tools\update-rennanmeldung.ps1 -OhnePull        # ohne git pull (z. B. zum Testen eines Branches)
#   .\tools\update-rennanmeldung.ps1 -Server test -Pfad /var/www/skweer-anmeldung
#
# Falls Windows das Skript blockiert, einmalig:
#   Set-ExecutionPolicy -Scope CurrentUser RemoteSigned

param(
    [string]$Server = "test",
    [string]$Pfad = "/var/www/skweer-anmeldung",
    [string]$Url = "http://test:8081/",
    [switch]$Composer,
    [switch]$OhnePull
)

$ErrorActionPreference = "Stop"

function Schritt([string]$text) {
    Write-Host ""
    Write-Host "==> $text" -ForegroundColor Cyan
}

function Pruefe([string]$was) {
    if ($LASTEXITCODE -ne 0) {
        Write-Host "FEHLER: $was (Exit-Code $LASTEXITCODE). Abbruch." -ForegroundColor Red
        exit 1
    }
}

# Immer im Projektordner arbeiten (eine Ebene ueber tools\)
$projekt = Split-Path -Parent $PSScriptRoot
Set-Location $projekt

# ---------- 1. Repository aktualisieren ----------
$branch = (git branch --show-current).Trim()
Pruefe "git branch"
if (-not $OhnePull) {
    Schritt "git pull ($branch)"
    $offen = git status --porcelain
    if ($offen) {
        Write-Host "Achtung: Es gibt lokale Aenderungen, die nicht committet sind:" -ForegroundColor Yellow
        $offen | ForEach-Object { Write-Host "  $_" }
    }
    git pull --ff-only
    Pruefe "git pull"
}
$stand = (git log -1 --format="%h %s").Trim()
Write-Host "Stand: $branch - $stand"

# ---------- 2. Tests ----------
Schritt "Tests"
if (Get-Command php -ErrorAction SilentlyContinue) {
    php tests/run.php | Select-Object -Last 1
    Pruefe "Tests fehlgeschlagen - nichts kopiert"
} else {
    Write-Host "PHP ist am Laptop nicht installiert - Tests uebersprungen." -ForegroundColor Yellow
}

# ---------- 3. Kopieren ----------
Schritt "Kopieren nach ${Server}:${Pfad}"
$teile = @("public", "src", "tools", "sql", "composer.json", "config.example.php")
scp -r @teile "${Server}:${Pfad}/"
Pruefe "scp"

# ---------- 4. Rechte (und optional Composer) auf dem Server ----------
Schritt "Rechte auf dem Server setzen"
$befehle = @(
    "set -e",
    "cd $Pfad",
    "sudo chown -R `$(id -un):www-data public src tools sql composer.json config.example.php",
    "find public src tools sql -type d -exec chmod 750 {} +",
    "find public src tools sql -type f -exec chmod 640 {} +",
    "chmod 640 composer.json config.example.php"
)
if ($Composer) {
    $befehle += @(
        "composer install --no-dev --no-interaction",
        "sudo chgrp -R www-data vendor composer.lock",
        "find vendor -type d -exec chmod 750 {} +",
        "find vendor -type f -exec chmod 640 {} +",
        "chmod 640 composer.lock"
    )
}
$befehle += "echo Rechte gesetzt."
# -t: damit sudo nach dem Passwort fragen kann. Keine doppelten Anfuehrungszeichen in den Befehlen:
# Windows PowerShell 5.1 gibt sie an ssh nicht zuverlaessig weiter.
ssh -t $Server ($befehle -join " && ")
Pruefe "Befehle auf dem Server"

Write-Host ""
Write-Host "Fertig: $stand" -ForegroundColor Green
Write-Host "Anmeldung:  $Url"
Write-Host "Verwaltung: ${Url}admin/"
Write-Host "Status:     ${Url}status.php"
