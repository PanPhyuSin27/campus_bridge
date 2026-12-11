# The supervisor owns this pipe. Its closure requests shutdown even if Node exits unexpectedly.
$ErrorActionPreference = 'Stop'
$spec = [Console]::ReadLine() | ConvertFrom-Json

Add-Type -TypeDefinition @'
using System;
using System.ComponentModel;
using System.Runtime.InteropServices;
using System.Text;
using System.Threading.Tasks;

public static class CampusBridgeService
{
    [StructLayout(LayoutKind.Sequential)]
    struct BasicLimits {
        public long ProcessTime, JobTime;
        public uint Flags;
        public UIntPtr MinWorkingSet, MaxWorkingSet;
        public uint ActiveProcessLimit;
        public UIntPtr Affinity;
        public uint PriorityClass, SchedulingClass;
    }

    [StructLayout(LayoutKind.Sequential)]
    struct ExtendedLimits {
        public BasicLimits Basic;
        public ulong ReadOperations, WriteOperations, OtherOperations, ReadBytes, WriteBytes, OtherBytes;
        public UIntPtr ProcessMemoryLimit, JobMemoryLimit, PeakProcessMemory, PeakJobMemory;
    }

    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
    struct Startup {
        public uint Size;
        public string Reserved, Desktop, Title;
        public uint X, Y, XSize, YSize, XChars, YChars, Fill, Flags;
        public ushort Show, ReservedSize;
        public IntPtr ReservedBytes, Input, Output, Error;
    }

    [StructLayout(LayoutKind.Sequential)]
    struct ProcessInfo {
        public IntPtr Process, Thread;
        public uint ProcessId, ThreadId;
    }

    [StructLayout(LayoutKind.Sequential)]
    struct SecurityAttributes {
        public uint Size;
        public IntPtr Descriptor;
        public int Inherit;
    }

    [DllImport("kernel32.dll", SetLastError = true)]
    static extern IntPtr CreateJobObject(IntPtr attributes, string name);
    [DllImport("kernel32.dll", SetLastError = true)]
    static extern bool SetInformationJobObject(IntPtr job, int informationClass, ref ExtendedLimits info, uint size);
    [DllImport("kernel32.dll", SetLastError = true)]
    static extern bool AssignProcessToJobObject(IntPtr job, IntPtr process);
    [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
    static extern bool CreateProcess(string application, StringBuilder command, IntPtr processAttributes,
        IntPtr threadAttributes, bool inherit, uint flags, IntPtr env, string cwd, ref Startup startup, out ProcessInfo info);
    [DllImport("kernel32.dll", CharSet = CharSet.Unicode, SetLastError = true)]
    static extern IntPtr CreateFile(string path, uint access, uint share, ref SecurityAttributes security,
        uint creation, uint flags, IntPtr template);
    [DllImport("kernel32.dll")]
    static extern IntPtr GetStdHandle(int which);
    [DllImport("kernel32.dll", SetLastError = true)]
    static extern bool SetHandleInformation(IntPtr handle, uint mask, uint flags);
    [DllImport("kernel32.dll")]
    static extern bool AttachConsole(uint process);
    [DllImport("kernel32.dll")]
    static extern bool SetConsoleCtrlHandler(IntPtr handler, bool ignore);
    [DllImport("kernel32.dll")]
    static extern bool GenerateConsoleCtrlEvent(uint signal, uint processGroup);
    [DllImport("kernel32.dll", SetLastError = true)]
    static extern uint ResumeThread(IntPtr thread);
    [DllImport("kernel32.dll")]
    static extern uint WaitForSingleObject(IntPtr handle, uint duration);
    [DllImport("kernel32.dll")]
    static extern bool GetExitCodeProcess(IntPtr process, out uint code);
    [DllImport("kernel32.dll")]
    static extern bool TerminateProcess(IntPtr process, uint exitCode);
    [DllImport("kernel32.dll")]
    static extern bool CloseHandle(IntPtr handle);

    static string Quote(string argument) {
        if (argument.Contains("\"")) throw new ArgumentException("Invalid service argument.");
        int bareLength = argument.TrimEnd('\\').Length;
        return "\"" + argument + new string('\\', argument.Length - bareLength) + "\"";
    }

    public static int Run(string executable, string[] args, string cwd, uint graceMs) {
        IntPtr job = CreateJobObject(IntPtr.Zero, null);
        if (job == IntPtr.Zero) throw new Win32Exception();
        IntPtr nullInput = new IntPtr(-1);
        ProcessInfo child = new ProcessInfo();
        try {
            var limits = new ExtendedLimits();
            limits.Basic.Flags = 0x2000; // Kill only processes in this job when its handle closes.
            if (!SetInformationJobObject(job, 9, ref limits, (uint)Marshal.SizeOf(limits))) throw new Win32Exception();

            // Read the control pipe in parallel with the service's process handle.
            Task<string> stop = Task.Factory.StartNew(() => Console.ReadLine(), TaskCreationOptions.LongRunning);
            var startup = new Startup();
            startup.Size = (uint)Marshal.SizeOf(startup);
            startup.Flags = 0x100;
            startup.Output = GetStdHandle(-11);
            startup.Error = GetStdHandle(-12);
            var security = new SecurityAttributes { Size = (uint)Marshal.SizeOf(typeof(SecurityAttributes)), Inherit = 1 };
            nullInput = CreateFile("NUL", 0x80000000, 3, ref security, 3, 0, IntPtr.Zero);
            if (nullInput == new IntPtr(-1)) throw new Win32Exception();
            startup.Input = nullInput;
            if (!SetHandleInformation(startup.Output, 1, 1) || !SetHandleInformation(startup.Error, 1, 1)) throw new Win32Exception();

            AttachConsole(0xffffffff);
            SetConsoleCtrlHandler(IntPtr.Zero, true);
            var command = new StringBuilder(Quote(executable));
            foreach (string arg in args) command.Append(' ').Append(Quote(arg));

            // Assign the suspended primary process before it can create descendants.
            if (!CreateProcess(null, command, IntPtr.Zero, IntPtr.Zero, true, 0x204, IntPtr.Zero, cwd, ref startup, out child))
                throw new Win32Exception();
            if (!AssignProcessToJobObject(job, child.Process)) {
                var error = new Win32Exception();
                TerminateProcess(child.Process, 1);
                throw error;
            }
            if (ResumeThread(child.Thread) == 0xffffffff) throw new Win32Exception();

            while (!stop.IsCompleted && WaitForSingleObject(child.Process, 100) == 258) {}
            if (stop.IsCompleted) {
                if (GenerateConsoleCtrlEvent(1, child.ProcessId)) WaitForSingleObject(child.Process, graceMs);
                return 0;
            }
            uint code;
            return GetExitCodeProcess(child.Process, out code) ? (int)code : 1;
        } finally {
            CloseHandle(job);
            if (child.Process != IntPtr.Zero) CloseHandle(child.Process);
            if (child.Thread != IntPtr.Zero) CloseHandle(child.Thread);
            if (nullInput != new IntPtr(-1)) CloseHandle(nullInput);
        }
    }
}
'@

try {
    exit [CampusBridgeService]::Run($spec.command, [string[]]$spec.args, $spec.cwd, [uint32]$spec.graceMs)
} catch {
    [Console]::Error.WriteLine('The Windows service guard could not start or supervise its child.')
    exit 1
}
