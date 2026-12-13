param([string]$Pptx, [string]$Pdf)
# Exporte une présentation en PDF avec PowerPoint (rendu réel, pour le contrôle visuel).
$ppt = New-Object -ComObject PowerPoint.Application
try {
  $pres = $ppt.Presentations.Open($Pptx, $true, $false, $false)
  $pres.SaveAs($Pdf, 32)  # 32 = PDF
  "diapositives: " + $pres.Slides.Count
  $pres.Close()
} finally {
  $ppt.Quit()
  [System.Runtime.InteropServices.Marshal]::ReleaseComObject($ppt) | Out-Null
}
