/* Linked into the Windows Dieharder build: stdin and every fopen() are
   binary, as on POSIX, so -g 200 (stdin_input_raw) and -g 201
   (file_input_raw) read raw bytes with no CRLF or ^Z translation. */
#ifdef _WIN32
#include <fcntl.h>
#include <io.h>
#include <stdio.h>
#include <stdlib.h>

__attribute__((constructor)) static void verity_binmode(void)
{
    _setmode(_fileno(stdin), _O_BINARY);
    _set_fmode(_O_BINARY);
}
#endif
