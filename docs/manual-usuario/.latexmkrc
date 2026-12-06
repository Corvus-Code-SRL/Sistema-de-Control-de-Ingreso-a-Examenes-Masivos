# Manual de Usuario de SCIEM: lualatex (Latin Modern), salida en build/.
$pdf_mode = 4;
$lualatex = 'lualatex -interaction=nonstopmode -file-line-error -halt-on-error %O %S';
$out_dir = 'build';
@default_files = ('main.tex');
# \include escribe un .aux por capítulo dentro de build/: las carpetas tienen que existir.
use File::Path qw(make_path);
make_path("$out_dir/capitulos", "$out_dir/apendices", "$out_dir/preliminares");
