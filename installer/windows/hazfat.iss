; HazFat ERP - Windows installer (Inno Setup 6). Build build\stage first with build.ps1, then:
;   ISCC.exe /DAppVersion=1.0.0 installer\windows\hazfat.iss
; Output: installer\windows\build\output\HazFat-Setup-<version>.exe

#ifndef AppVersion
  #define AppVersion "1.0.0"
#endif

[Setup]
AppId={{6F3A2E61-9B0D-4C7E-A1E4-48A3F0C5D2B7}
AppName=HazFat ERP
AppVersion={#AppVersion}
AppVerName=HazFat ERP {#AppVersion}
AppPublisher=HazFat
DefaultDirName=C:\HazFat
DisableProgramGroupPage=yes
DisableDirPage=no
PrivilegesRequired=admin
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0
OutputDir=build\output
OutputBaseFilename=HazFat-Setup-{#AppVersion}
Compression=lzma2/ultra64
SolidCompression=yes
WizardStyle=modern
SetupLogging=yes
UninstallDisplayName=HazFat ERP
CloseApplications=no

[Languages]
#if FileExists(CompilerPath + "Languages\Arabic.isl")
Name: "arabic"; MessagesFile: "compiler:Languages\Arabic.isl"
#endif
Name: "english"; MessagesFile: "compiler:Default.isl"

[InstallDelete]
; an upgrade replaces the program files cleanly; data, .env and storage stay
Type: filesandordirs; Name: "{app}\app\app"
Type: filesandordirs; Name: "{app}\app\vendor"
Type: filesandordirs; Name: "{app}\app\resources"
Type: filesandordirs; Name: "{app}\app\routes"
Type: filesandordirs; Name: "{app}\app\config"
Type: filesandordirs; Name: "{app}\app\database"
Type: filesandordirs; Name: "{app}\app\public"
Type: filesandordirs; Name: "{app}\app\bootstrap\cache\*.php"
Type: filesandordirs; Name: "{app}\php"
Type: filesandordirs; Name: "{app}\installer-conf"

[Files]
Source: "build\stage\*"; DestDir: "{app}"; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "build\vc_redist.x64.exe"; DestDir: "{tmp}"; Flags: deleteafterinstall

[Icons]
Name: "{commondesktop}\HazFat ERP"; Filename: "{app}\HazFat ERP.url"
Name: "{autoprograms}\HazFat ERP\HazFat ERP"; Filename: "{app}\HazFat ERP.url"
Name: "{autoprograms}\HazFat ERP\Backups folder"; Filename: "{app}\backups"
Name: "{autoprograms}\HazFat ERP\Uninstall HazFat ERP"; Filename: "{uninstallexe}"

[Run]
Filename: "{app}\HazFat ERP.url"; Description: "Open HazFat ERP"; Flags: shellexec postinstall nowait skipifsilent

[UninstallRun]
Filename: "powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -File ""{app}\scripts\uninstall.ps1"""; Flags: runhidden waituntilterminated; RunOnceId: "HazFatServices"

[UninstallDelete]
Type: files; Name: "{app}\HazFat ERP.url"

[Code]
// before an upgrade copies files, stop the running services that hold them open
function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  Code: Integer;
  Script: String;
begin
  Result := '';
  Script := ExpandConstant('{app}\scripts\stop-services.ps1');
  if FileExists(Script) then
    Exec('powershell.exe', '-NoProfile -ExecutionPolicy Bypass -File "' + Script + '"', '', SW_HIDE, ewWaitUntilTerminated, Code);
end;

var
  SetupFailed: Boolean;

// a silent install (/VERYSILENT) reports a failed setup.ps1 through the exit code
function GetCustomSetupExitCode: Integer;
begin
  if SetupFailed then
    Result := 1
  else
    Result := 0;
end;

// after the files: the Visual C++ runtime, then setup.ps1 (database, web server, migrations); a failure is shown
procedure CurStepChanged(CurStep: TSetupStep);
var
  Code: Integer;
begin
  if CurStep = ssPostInstall then
  begin
    WizardForm.StatusLabel.Caption := 'Installing the Visual C++ runtime...';
    Exec(ExpandConstant('{tmp}\vc_redist.x64.exe'), '/install /quiet /norestart', '', SW_HIDE, ewWaitUntilTerminated, Code);
    WizardForm.StatusLabel.Caption := 'Setting up the database and the web server (a few minutes)...';
    if not Exec('powershell.exe', '-NoProfile -ExecutionPolicy Bypass -File "' + ExpandConstant('{app}\scripts\setup.ps1') + '"',
      '', SW_HIDE, ewWaitUntilTerminated, Code) or (Code <> 0) then
    begin
      SetupFailed := True;
      SuppressibleMsgBox('HazFat setup did not finish (code ' + IntToStr(Code) + '). Details: ' + ExpandConstant('{app}\logs\setup.log')
        + #13#10 + 'Fix the cause and run this installer again: your data is kept.', mbError, MB_OK, IDOK);
    end;
  end;
end;
