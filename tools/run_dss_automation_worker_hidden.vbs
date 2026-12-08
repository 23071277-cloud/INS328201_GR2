Option Explicit

Dim shell, fileSystem, scriptDirectory, projectDirectory, powerShellPath
Dim logPath, command, exitCode

Set fileSystem = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

scriptDirectory = fileSystem.GetParentFolderName(WScript.ScriptFullName)
projectDirectory = fileSystem.GetParentFolderName(scriptDirectory)
powerShellPath = shell.ExpandEnvironmentStrings("%SystemRoot%") _
    & "\System32\WindowsPowerShell\v1.0\powershell.exe"
logPath = fileSystem.BuildPath(projectDirectory, "storage\logs\dss_automation_worker.log")

On Error Resume Next
shell.CurrentDirectory = projectDirectory
command = Quote(powerShellPath) _
    & " -NoLogo -NoProfile -NonInteractive -ExecutionPolicy Bypass -File " _
    & Quote(fileSystem.BuildPath(scriptDirectory, "run_dss_automation_worker.ps1"))
exitCode = shell.Run(command, 0, True)

If Err.Number <> 0 Then
    AppendLog fileSystem, logPath, "ERROR: Hidden worker launcher failed: " & Err.Description
    WScript.Quit 2
End If
On Error GoTo 0

If exitCode <> 0 Then
    AppendLog fileSystem, logPath, "ERROR: Hidden worker launcher exited with code " & exitCode & "."
End If
WScript.Quit exitCode

Function Quote(value)
    Quote = Chr(34) & value & Chr(34)
End Function

Sub AppendLog(fs, path, message)
    On Error Resume Next
    Dim folder, stream
    folder = fs.GetParentFolderName(path)
    If Not fs.FolderExists(folder) Then
        fs.CreateFolder folder
    End If
    Set stream = fs.OpenTextFile(path, 8, True)
    stream.WriteLine Now & " " & message
    stream.Close
End Sub
