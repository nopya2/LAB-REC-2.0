# Crée la clé de signature de l'APK release LAB REC et le fichier android/signature.properties.
# À lancer une seule fois, par vous, dans PowerShell : .\creer-cle-signature.ps1
#
# IMPORTANT : sauvegardez la clé (.jks) et ses mots de passe hors de ce PC (coffre-fort, clé USB chiffrée).
# Sans elle, aucune mise à jour de l'appli ne pourra plus être installée sur les téléphones déjà équipés :
# il faudrait désinstaller puis réinstaller l'appli partout.
param(
    [string]$Cle = (Join-Path $env:USERPROFILE ".labrec\labrec-release.jks"),
    [string]$Alias = "labrec"
)
$ErrorActionPreference = "Stop"
$ici = Split-Path -Parent $MyInvocation.MyCommand.Path
$proprietes = Join-Path $ici "signature.properties"

if (Test-Path $Cle) { throw "La clé existe déjà : $Cle. Supprimez-la seulement si vous êtes sûr de ne plus en avoir besoin." }

$keytool = @(
    "$env:JAVA_HOME\bin\keytool.exe",
    "C:\Program Files\Android\Android Studio\jbr\bin\keytool.exe"
) | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1
if (-not $keytool) { $keytool = (Get-Command keytool -ErrorAction SilentlyContinue).Source }
if (-not $keytool) { throw "keytool introuvable : installez Android Studio ou un JDK." }

New-Item -ItemType Directory -Force (Split-Path -Parent $Cle) | Out-Null

$mdp1 = Read-Host "Mot de passe de la clé (12 caractères minimum)" -AsSecureString
$mdp2 = Read-Host "Confirmez le mot de passe" -AsSecureString
$clair = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($mdp1))
$clair2 = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($mdp2))
if ($clair -ne $clair2) { throw "Les deux mots de passe sont différents." }
if ($clair.Length -lt 12) { throw "Mot de passe trop court (12 caractères minimum)." }
$organisation = Read-Host "Organisation (ex. : LAB REC)"
if (-not $organisation) { $organisation = "LAB REC" }

# Validité de 30 ans : la même clé doit servir pendant toute la vie de l'appli.
& $keytool -genkeypair -v -keystore $Cle -alias $Alias -keyalg RSA -keysize 4096 -validity 10950 `
    -storepass $clair -keypass $clair -dname "CN=$organisation, O=$organisation, C=GA"
if ($LASTEXITCODE -ne 0) { throw "keytool a échoué." }

$chemin = $Cle.Replace('\', '/')
@"
# Signature de l'APK release LAB REC : NE PAS VERSIONNER (ignoré par git).
storeFile=$chemin
storePassword=$clair
keyAlias=$Alias
keyPassword=$clair
"@ | Set-Content -Encoding ascii $proprietes

Write-Host ""
Write-Host "Clé créée : $Cle"
Write-Host "Réglages : $proprietes"
Write-Host "Sauvegardez maintenant la clé et son mot de passe hors de ce PC."
Write-Host "Ensuite : .\gradlew.bat :app:assembleRelease, puis régénérez le dossier aide/ (docs/outils/README.md)."
