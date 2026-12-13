cmake_minimum_required(VERSION 3.22.1)
project(divingos_native C)

set(LDC ${CMAKE_CURRENT_SOURCE_DIR}/libdivecomputer)

# Same sources and feature defines as upstream contrib/android/Android.mk.
file(STRINGS ${LDC}/sources.txt LDC_SOURCES)
list(TRANSFORM LDC_SOURCES PREPEND ${LDC}/)

add_library(divecomputer STATIC ${LDC_SOURCES})
target_include_directories(divecomputer
    PUBLIC ${LDC}/include ${LDC}/generated
    PRIVATE ${LDC}/src)
target_compile_definitions(divecomputer PRIVATE
    ENABLE_LOGGING HAVE_VERSION_SUFFIX HAVE_PTHREAD_H HAVE_STRERROR_R
    HAVE_CLOCK_GETTIME HAVE_LOCALTIME_R HAVE_GMTIME_R HAVE_TIMEGM HAVE_STRUCT_TM_TM_GMTOFF)
target_compile_options(divecomputer PRIVATE -w)

# The JNI bridge is the only shared object shipped; libdivecomputer (LGPL-2.1)
# is linked into it. See libdivecomputer/VENDORED.txt.
add_library(divecomputer_jni SHARED divecomputer_jni.c)
target_link_libraries(divecomputer_jni divecomputer log)
