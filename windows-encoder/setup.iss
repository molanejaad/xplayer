; Videro Optimizer installer (Inno Setup 6.3+ / 7): one file with the optimizer and FFmpeg inside.
; Built by build-setup.ps1: ISCC /DAppVersion=2 /DFfmpegDir=<folder with ffmpeg.exe and ffprobe.exe> setup.iss

#ifndef AppVersion
  #define AppVersion "1"
#endif
#ifndef FfmpegDir
  #error Pass /DFfmpegDir=<folder with ffmpeg.exe and ffprobe.exe>
#endif

[Setup]
; Keep this AppId for ever: Windows uses it to recognise updates of the same program.
AppId={{2E8C4B1A-7F3D-4A59-B6E0-9C1D5F7A3B42}
AppName=Videro Optimizer
AppVerName=Videro Optimizer {#AppVersion}
AppVersion={#AppVersion}.0
VersionInfoVersion={#AppVersion}.0.0.0
AppPublisher=Videro
AppPublisherURL=https://videro.ir
AppSupportURL=https://videro.ir
PrivilegesRequired=lowest
DefaultDirName={localappdata}\Programs\Videro Optimizer
DisableDirPage=yes
DisableProgramGroupPage=yes
UninstallDisplayName=بهینه‌ساز ویدرو
UninstallDisplayIcon={app}\VideroOptimizer.exe
SetupIconFile=dist\videro.ico
OutputDir=dist
OutputBaseFilename=Videro-Optimizer-Setup
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0
Compression=lzma2/ultra64
SolidCompression=yes
LZMAUseSeparateProcess=yes
WizardStyle=modern
CloseApplications=force
ShowLanguageDialog=no

[Languages]
Name: "fa"; MessagesFile: "..\windows-player\Farsi.isl"

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

[Files]
Source: "dist\VideroOptimizer.exe"; DestDir: "{app}"; Flags: ignoreversion
; FFmpeg (gyan.dev essentials build, GPL v3): the optimizer finds it in its tools folder.
Source: "{#FfmpegDir}\ffmpeg.exe"; DestDir: "{app}\tools"; Flags: ignoreversion
Source: "{#FfmpegDir}\ffprobe.exe"; DestDir: "{app}\tools"; Flags: ignoreversion
Source: "{#FfmpegDir}\..\LICENSE"; DestDir: "{app}\tools"; DestName: "FFmpeg-LICENSE.txt"; Flags: ignoreversion skipifsourcedoesntexist
Source: "{#FfmpegDir}\..\README.txt"; DestDir: "{app}\tools"; DestName: "FFmpeg-README.txt"; Flags: ignoreversion skipifsourcedoesntexist

[Icons]
Name: "{autoprograms}\بهینه‌ساز ویدرو"; Filename: "{app}\VideroOptimizer.exe"
Name: "{autodesktop}\بهینه‌ساز ویدرو"; Filename: "{app}\VideroOptimizer.exe"; Tasks: desktopicon

[Run]
Filename: "{app}\VideroOptimizer.exe"; Description: "{cm:LaunchProgram,بهینه‌ساز ویدرو}"; Flags: nowait postinstall skipifsilent

[UninstallDelete]
Type: filesandordirs; Name: "{app}"
