/* Hand-written config.h for building TestU01 1.2.3 with zig cc
   (x86_64-windows-gnu, mingw-w64 libc). Replaces the autoconf output:
   this PC has no make/sh toolchain for ./configure. Only the macros
   TestU01's sources actually test are set. */
#ifndef VERITY_TESTU01_CONFIG_H
#define VERITY_TESTU01_CONFIG_H

#define HAVE_ERF 1
#define HAVE_LGAMMA 1
#define HAVE_LOG1P 1
#define HAVE_LONG_LONG 1
#define HAVE_INTTYPES_H 1
#define HAVE_STDINT_H 1
#define HAVE_STDLIB_H 1
#define HAVE_STRING_H 1
#define HAVE_SYS_STAT_H 1
#define HAVE_SYS_TYPES_H 1
#define HAVE_UINT32_T 1
#define HAVE_UINT8_T 1
#define HAVE_WINDOWS_H 1
#define STDC_HEADERS 1
/* Not set: HAVE_RANDOM (mingw has no random()), HAVE_SYS_UTSNAME_H,
   HAVE_UNISTD_H (only used for gethostname, which mingw puts in winsock),
   HAVE_GMP_H, HAVE_MATHEMATICA, WORDS_BIGENDIAN (x86-64 is little-endian). */

#define PACKAGE "testu01"
#define PACKAGE_NAME "TestU01"
#define PACKAGE_VERSION "1.2.3"
#define PACKAGE_STRING "TestU01 1.2.3"
#define VERSION "1.2.3"

#endif
