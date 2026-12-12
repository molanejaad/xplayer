; Videro for Windows installer (Inno Setup 6.3+ / 7).
; Built by build-setup.ps1, which passes the version: ISCC /DAppVersion=2 setup.iss
; The same file installs fresh and updates silently from inside the app (/VERYSILENT).

#ifndef AppVersion
  #define AppVersion "1"
#endif

[Setup]
; Keep this AppId for ever: Windows uses it to recognise updates of the same program.
AppId={{6B1F0C7E-4D7A-4C61-9E2B-5B1D8A0F3C21}
AppName=Videro
AppVerName=Videro {#AppVersion}
AppVersion={#AppVersion}.0
VersionInfoVersion={#AppVersion}.0.0.0
AppPublisher=Videro
AppPublisherURL=https://videro.ir
AppSupportURL=https://videro.ir
AppUpdatesURL=https://videro.ir
; Per-user install: no administrator prompt, and the app can update itself without one.
PrivilegesRequired=lowest
DefaultDirName={localappdata}\Programs\Videro
DisableDirPage=yes
DisableProgramGroupPage=yes
DefaultGroupName=Videro
UninstallDisplayName=Videro
UninstallDisplayIcon={app}\Videro.exe
SetupIconFile=dist\Videro.ico
OutputDir=dist
OutputBaseFilename=Videro-Setup-{#AppVersion}
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern
CloseApplications=force
RestartApplications=no
ShowLanguageDialog=no

[Languages]
Name: "fa"; MessagesFile: "Farsi.isl"

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

[Files]
Source: "dist\Videro.exe"; DestDir: "{app}"; Flags: ignoreversion
Source: "dist\libmpv-2.dll"; DestDir: "{app}"; Flags: ignoreversion

[Icons]
Name: "{autoprograms}\Videro"; Filename: "{app}\Videro.exe"
Name: "{autodesktop}\Videro"; Filename: "{app}\Videro.exe"; Tasks: desktopicon

[Run]
; After a normal install: offer to open. After the in-app silent update: open again on its own.
Filename: "{app}\Videro.exe"; Description: "{cm:LaunchProgram,ویدرو}"; Flags: nowait postinstall skipifsilent
Filename: "{app}\Videro.exe"; Flags: nowait; Check: WizardSilent

[UninstallDelete]
Type: filesandordirs; Name: "{app}"
