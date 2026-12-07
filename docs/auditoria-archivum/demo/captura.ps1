# Guarda en un PNG la ventana de evidencias.bat, aunque otra ventana la tape. Uso: captura.ps1 <archivo.png>
param([string]$Archivo)
Add-Type @"
using System;
using System.Text;
using System.Runtime.InteropServices;
public class Ventana {
  public delegate bool Visitar(IntPtr h, IntPtr p);
  [DllImport("user32.dll")] public static extern bool EnumWindows(Visitar v, IntPtr p);
  [DllImport("user32.dll")] public static extern int GetWindowText(IntPtr h, StringBuilder s, int n);
  [DllImport("user32.dll")] public static extern bool IsWindowVisible(IntPtr h);
  [DllImport("user32.dll")] public static extern bool SetProcessDPIAware();
  [DllImport("user32.dll")] public static extern bool GetWindowRect(IntPtr h, out Rect r);
  [DllImport("user32.dll")] public static extern bool PrintWindow(IntPtr h, IntPtr dc, uint f);
  [StructLayout(LayoutKind.Sequential)] public struct Rect { public int Left, Top, Right, Bottom; }
  public static IntPtr Buscar(string texto) {
    IntPtr hallada = IntPtr.Zero;
    EnumWindows((h, p) => {
      var s = new StringBuilder(512); GetWindowText(h, s, 512);
      if (IsWindowVisible(h) && s.ToString().Contains(texto)) { hallada = h; return false; }
      return true;
    }, IntPtr.Zero);
    return hallada;
  }
}
"@
Add-Type -AssemblyName System.Drawing
[Ventana]::SetProcessDPIAware() | Out-Null
$h = [Ventana]::Buscar($env:TITULO)
if ($h -eq [IntPtr]::Zero) { Write-Error "No se encontró la ventana"; exit 1 }
$r = New-Object Ventana+Rect
[Ventana]::GetWindowRect($h, [ref]$r) | Out-Null
$imagen = New-Object System.Drawing.Bitmap ($r.Right - $r.Left), ($r.Bottom - $r.Top)
$g = [System.Drawing.Graphics]::FromImage($imagen)
$dc = $g.GetHdc()
[Ventana]::PrintWindow($h, $dc, 2) | Out-Null
$g.ReleaseHdc($dc)
$imagen.Save($Archivo, [System.Drawing.Imaging.ImageFormat]::Png)
