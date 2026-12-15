

# Only unused library code is removed. The app itself is kept whole: the C code calls into it by name.
-dontobfuscate
-keep class com.divingos.mobile.** { *; }
-keep class com.hoho.android.usbserial.** { *; }
