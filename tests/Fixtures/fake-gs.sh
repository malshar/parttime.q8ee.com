#!/bin/sh
# Stand-in for Ghostscript in tests: writes the output file with a PDF magic header followed by
# the base names of the input files, in order.
out=""
for arg in "$@"; do
  case "$arg" in -sOutputFile=*) out="${arg#-sOutputFile=}" ;; esac
done
[ "${FAKE_GS_FAIL:-0}" = "1" ] && { echo "merge failed" >&2; exit 1; }
printf '%%PDF-1.4 merged\n' > "$out"
for arg in "$@"; do
  case "$arg" in -*) ;; *) basename "$arg" >> "$out" ;; esac
done
