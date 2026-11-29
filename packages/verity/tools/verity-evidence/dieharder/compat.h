/* Force-included (-include) into every Dieharder 3.31.1 file when building
   with zig cc for x86_64-windows-gnu. Supplies what glibc gives Dieharder
   and mingw-w64 does not. No Dieharder source file is changed. */
#ifndef VERITY_DIEHARDER_COMPAT_H
#define VERITY_DIEHARDER_COMPAT_H
#include <sys/types.h>
#ifdef _WIN32
typedef unsigned int uint;
typedef unsigned long ulong;
#endif
#endif
