/*
 * JNI bridge between the divingOS Android app and libdivecomputer.
 *
 * Serial I/O is supplied by Kotlin (usb-serial-for-android) through
 * libdivecomputer's custom iostream, so any serial-transport dive computer
 * libdivecomputer supports (e.g. Scubapro Mantis on its CP210x cradle) can
 * be downloaded from an Android phone over USB-OTG.
 *
 * Every parsed dive is handed back to Kotlin as one JSON object; Kotlin owns
 * storage. The raw dive bytes travel with it (base64) so dives can be
 * re-parsed later by a newer libdivecomputer, or uploaded to the website.
 */

#include <jni.h>
#include <stdarg.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <math.h>
#include <time.h>
#include <android/log.h>

#include <libdivecomputer/context.h>
#include <libdivecomputer/custom.h>
#include <libdivecomputer/descriptor.h>
#include <libdivecomputer/device.h>
#include <libdivecomputer/iterator.h>
#include <libdivecomputer/parser.h>
#include <libdivecomputer/version.h>

#define TAG "divecomputer"

/* ---------------------------------------------------------------- strings */

typedef struct {
	char *buf;
	size_t len;
	size_t cap;
} sb_t;

static void sb_reserve (sb_t *s, size_t extra)
{
	if (s->len + extra + 1 <= s->cap)
		return;
	size_t cap = s->cap ? s->cap : 4096;
	while (cap < s->len + extra + 1)
		cap *= 2;
	char *buf = realloc (s->buf, cap);
	if (buf == NULL)
		abort ();
	s->buf = buf;
	s->cap = cap;
}

static void sb_add (sb_t *s, const char *str)
{
	size_t n = strlen (str);
	sb_reserve (s, n);
	memcpy (s->buf + s->len, str, n);
	s->len += n;
	s->buf[s->len] = '\0';
}

static void sb_printf (sb_t *s, const char *fmt, ...)
{
	va_list ap;
	va_start (ap, fmt);
	int n = vsnprintf (NULL, 0, fmt, ap);
	va_end (ap);
	if (n <= 0)
		return;
	sb_reserve (s, (size_t) n);
	va_start (ap, fmt);
	vsnprintf (s->buf + s->len, (size_t) n + 1, fmt, ap);
	va_end (ap);
	s->len += (size_t) n;
}

static void sb_json_string (sb_t *s, const char *str)
{
	sb_add (s, "\"");
	for (const unsigned char *p = (const unsigned char *) (str ? str : ""); *p; p++) {
		switch (*p) {
		case '"':  sb_add (s, "\\\""); break;
		case '\\': sb_add (s, "\\\\"); break;
		case '\n': sb_add (s, "\\n"); break;
		case '\r': sb_add (s, "\\r"); break;
		case '\t': sb_add (s, "\\t"); break;
		default:
			if (*p < 0x20)
				sb_printf (s, "\\u%04x", *p);
			else {
				char c[2] = {(char) *p, 0};
				sb_add (s, c);
			}
		}
	}
	sb_add (s, "\"");
}

/* JSON has no NaN/Infinity; emit null for anything non-finite. */
static void sb_number (sb_t *s, double value)
{
	if (isfinite (value))
		sb_printf (s, "%.4g", value);
	else
		sb_add (s, "null");
}

static void sb_hex (sb_t *s, const unsigned char *data, unsigned int size)
{
	sb_add (s, "\"");
	for (unsigned int i = 0; i < size; i++)
		sb_printf (s, "%02x", data[i]);
	sb_add (s, "\"");
}

static void sb_base64 (sb_t *s, const unsigned char *data, unsigned int size)
{
	static const char table[] = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
	sb_reserve (s, (size + 2) / 3 * 4 + 2);
	s->buf[s->len++] = '"';
	for (unsigned int i = 0; i < size; i += 3) {
		unsigned int n = data[i] << 16;
		if (i + 1 < size) n |= data[i + 1] << 8;
		if (i + 2 < size) n |= data[i + 2];
		s->buf[s->len++] = table[(n >> 18) & 63];
		s->buf[s->len++] = table[(n >> 12) & 63];
		s->buf[s->len++] = i + 1 < size ? table[(n >> 6) & 63] : '=';
		s->buf[s->len++] = i + 2 < size ? table[n & 63] : '=';
	}
	s->buf[s->len++] = '"';
	s->buf[s->len] = '\0';
}

/* ---------------------------------------------------------------- logging */

/* The last libdivecomputer log lines are returned with every result so a
 * failed download can be diagnosed from the phone. */
typedef struct {
	sb_t text;
	int lines;
} logbuf_t;

static void logfunc (dc_context_t *context, dc_loglevel_t loglevel, const char *file, unsigned int line, const char *function, const char *message, void *userdata)
{
	(void) context; (void) file; (void) line;
	logbuf_t *log = (logbuf_t *) userdata;
	const char *level = loglevel == DC_LOGLEVEL_ERROR ? "E" : loglevel == DC_LOGLEVEL_WARNING ? "W" : loglevel == DC_LOGLEVEL_INFO ? "I" : "D";
	__android_log_print (loglevel <= DC_LOGLEVEL_WARNING ? ANDROID_LOG_WARN : ANDROID_LOG_DEBUG, TAG, "%s: %s", function, message);

	if (log->lines >= 400 || log->text.len > 64 * 1024) {
		return;
	}
	sb_printf (&log->text, "%s %s: %s\n", level, function, message);
	log->lines++;
}

static dc_context_t *new_context (logbuf_t *log, int verbose)
{
	dc_context_t *context = NULL;
	if (dc_context_new (&context) != DC_STATUS_SUCCESS)
		return NULL;
	dc_context_set_loglevel (context, verbose ? DC_LOGLEVEL_DEBUG : DC_LOGLEVEL_WARNING);
	dc_context_set_logfunc (context, logfunc, log);
	return context;
}

static const char *status_name (dc_status_t status)
{
	switch (status) {
	case DC_STATUS_SUCCESS: return "success";
	case DC_STATUS_DONE: return "done";
	case DC_STATUS_UNSUPPORTED: return "unsupported";
	case DC_STATUS_INVALIDARGS: return "invalid arguments";
	case DC_STATUS_NOMEMORY: return "out of memory";
	case DC_STATUS_NODEVICE: return "no device";
	case DC_STATUS_NOACCESS: return "access denied";
	case DC_STATUS_IO: return "input/output error";
	case DC_STATUS_TIMEOUT: return "timeout";
	case DC_STATUS_PROTOCOL: return "protocol error";
	case DC_STATUS_DATAFORMAT: return "data format error";
	case DC_STATUS_CANCELLED: return "cancelled";
	default: return "unknown error";
	}
}

/* ---------------------------------------------------------------- descriptors */

static dc_descriptor_t *find_descriptor (const char *vendor, const char *product)
{
	dc_iterator_t *iterator = NULL;
	dc_descriptor_t *descriptor = NULL, *match = NULL;
	if (dc_descriptor_iterator_new (&iterator, NULL) != DC_STATUS_SUCCESS)
		return NULL;
	while (dc_iterator_next (iterator, &descriptor) == DC_STATUS_SUCCESS) {
		if (match == NULL &&
			strcmp (dc_descriptor_get_vendor (descriptor), vendor) == 0 &&
			strcmp (dc_descriptor_get_product (descriptor), product) == 0) {
			match = descriptor;
		} else {
			dc_descriptor_free (descriptor);
		}
	}
	dc_iterator_free (iterator);
	return match;
}

/* ---------------------------------------------------------------- dive → JSON */

#define MAX_TANKS 8
#define MAX_EVENTS 4

/* One sample's values are collected here and written as a single JSON
 * object when the next DC_SAMPLE_TIME (or the end) arrives, so repeated
 * values such as per-tank pressures never produce duplicate keys. */
typedef struct {
	sb_t *out;
	unsigned int count;
	int open;
	double time_s, depth, temp, cns, ppo2, deco_depth;
	unsigned int ntank;
	unsigned int tank[MAX_TANKS];
	double pressure[MAX_TANKS];
	unsigned int nevent;
	unsigned int event[MAX_EVENTS];
	int rbt, heartbeat, bearing, gasmix, deco_type, deco_time;
} sample_state_t;

static const char *event_name (unsigned int type)
{
	static const char *names[] = {
		"none", "decostop", "rbt", "ascent", "ceiling", "workload", "transmitter",
		"violation", "bookmark", "surface", "safetystop", "gaschange",
		"safetystop_voluntary", "safetystop_mandatory", "deepstop",
		"ceiling_safetystop", "floor", "divetime", "maxdepth", "olf", "po2",
		"airtime", "rgbm", "heading", "tissuelevel", "gaschange2"};
	return type < sizeof (names) / sizeof (names[0]) ? names[type] : "other";
}

static void reset_sample (sample_state_t *st, double time_s)
{
	st->open = 1;
	st->time_s = time_s;
	st->depth = st->temp = st->cns = st->ppo2 = st->deco_depth = NAN;
	st->ntank = st->nevent = 0;
	st->rbt = st->heartbeat = st->bearing = st->gasmix = st->deco_type = st->deco_time = -1;
}

static void flush_sample (sample_state_t *st)
{
	if (!st->open)
		return;
	sb_t *s = st->out;
	sb_add (s, st->count++ ? ",{\"t\":" : "{\"t\":");
	sb_printf (s, "%.1f", st->time_s);
	if (!isnan (st->depth)) { sb_add (s, ",\"d\":"); sb_number (s, st->depth); }
	if (!isnan (st->temp)) { sb_add (s, ",\"temp\":"); sb_number (s, st->temp); }
	if (st->ntank) {
		sb_add (s, ",\"p\":[");
		for (unsigned int i = 0; i < st->ntank; i++) {
			sb_printf (s, i ? ",[%u," : "[%u,", st->tank[i]);
			sb_number (s, st->pressure[i]);
			sb_add (s, "]");
		}
		sb_add (s, "]");
	}
	if (st->nevent) {
		sb_add (s, ",\"ev\":[");
		for (unsigned int i = 0; i < st->nevent; i++) {
			if (i) sb_add (s, ",");
			sb_json_string (s, event_name (st->event[i]));
		}
		sb_add (s, "]");
	}
	if (st->rbt >= 0) sb_printf (s, ",\"rbt\":%d", st->rbt);
	if (st->heartbeat >= 0) sb_printf (s, ",\"hr\":%d", st->heartbeat);
	if (st->bearing >= 0) sb_printf (s, ",\"bearing\":%d", st->bearing);
	if (st->gasmix >= 0) sb_printf (s, ",\"gas\":%d", st->gasmix);
	if (!isnan (st->cns)) { sb_add (s, ",\"cns\":"); sb_number (s, st->cns * 100.0); }
	if (!isnan (st->ppo2)) { sb_add (s, ",\"ppo2\":"); sb_number (s, st->ppo2); }
	if (st->deco_type >= 0) {
		sb_printf (s, ",\"deco\":{\"type\":%d,\"time\":%d,\"depth\":", st->deco_type, st->deco_time);
		sb_number (s, st->deco_depth);
		sb_add (s, "}");
	}
	sb_add (s, "}");
	st->open = 0;
}

static void sample_cb (dc_sample_type_t type, const dc_sample_value_t *value, void *userdata)
{
	sample_state_t *st = (sample_state_t *) userdata;

	if (type == DC_SAMPLE_TIME) {
		flush_sample (st);
		reset_sample (st, value->time / 1000.0);
		return;
	}
	if (!st->open)
		return; /* data before the first timestamp has nothing to attach to */

	switch (type) {
	case DC_SAMPLE_DEPTH: st->depth = value->depth; break;
	case DC_SAMPLE_TEMPERATURE: st->temp = value->temperature; break;
	case DC_SAMPLE_PRESSURE:
		if (st->ntank < MAX_TANKS) {
			st->tank[st->ntank] = value->pressure.tank;
			st->pressure[st->ntank] = value->pressure.value;
			st->ntank++;
		}
		break;
	case DC_SAMPLE_EVENT:
		if (value->event.type != SAMPLE_EVENT_NONE && st->nevent < MAX_EVENTS)
			st->event[st->nevent++] = value->event.type;
		break;
	case DC_SAMPLE_RBT: st->rbt = (int) value->rbt; break;
	case DC_SAMPLE_HEARTBEAT: st->heartbeat = (int) value->heartbeat; break;
	case DC_SAMPLE_BEARING: st->bearing = (int) value->bearing; break;
	case DC_SAMPLE_CNS: st->cns = value->cns; break;
	case DC_SAMPLE_PPO2: st->ppo2 = value->ppo2.value; break;
	case DC_SAMPLE_GASMIX: st->gasmix = (int) value->gasmix; break;
	case DC_SAMPLE_DECO:
		st->deco_type = (int) value->deco.type;
		st->deco_time = (int) value->deco.time;
		st->deco_depth = value->deco.depth;
		break;
	default:
		break;
	}
}

static void field_number (sb_t *s, dc_parser_t *parser, const char *key, dc_field_type_t type)
{
	double value = 0;
	if (dc_parser_get_field (parser, type, 0, &value) == DC_STATUS_SUCCESS) {
		sb_printf (s, ",\"%s\":", key);
		sb_number (s, value);
	}
}

/* Parses one dive into a JSON object appended to `out`. Returns 0 on failure. */
static int dive_to_json (sb_t *out, dc_parser_t *parser, const unsigned char *data, unsigned int size, const unsigned char *fingerprint, unsigned int fsize)
{
	sb_add (out, "{\"fingerprint\":");
	sb_hex (out, fingerprint, fsize);

	dc_datetime_t dt = {0};
	if (dc_parser_get_datetime (parser, &dt) == DC_STATUS_SUCCESS) {
		sb_printf (out, ",\"datetime\":\"%04d-%02d-%02dT%02d:%02d:%02d\"", dt.year, dt.month, dt.day, dt.hour, dt.minute, dt.second);
		if (dt.timezone != DC_TIMEZONE_NONE)
			sb_printf (out, ",\"utcOffset\":%d", dt.timezone);
	}

	unsigned int divetime = 0;
	if (dc_parser_get_field (parser, DC_FIELD_DIVETIME, 0, &divetime) == DC_STATUS_SUCCESS)
		sb_printf (out, ",\"divetime\":%u", divetime);
	field_number (out, parser, "maxdepth", DC_FIELD_MAXDEPTH);
	field_number (out, parser, "avgdepth", DC_FIELD_AVGDEPTH);
	field_number (out, parser, "tempSurface", DC_FIELD_TEMPERATURE_SURFACE);
	field_number (out, parser, "tempMin", DC_FIELD_TEMPERATURE_MINIMUM);
	field_number (out, parser, "tempMax", DC_FIELD_TEMPERATURE_MAXIMUM);
	field_number (out, parser, "atmospheric", DC_FIELD_ATMOSPHERIC);

	dc_salinity_t salinity = {0};
	if (dc_parser_get_field (parser, DC_FIELD_SALINITY, 0, &salinity) == DC_STATUS_SUCCESS)
		sb_printf (out, ",\"water\":\"%s\"", salinity.type == DC_WATER_SALT ? "salt" : "fresh");

	dc_divemode_t mode = DC_DIVEMODE_OC;
	if (dc_parser_get_field (parser, DC_FIELD_DIVEMODE, 0, &mode) == DC_STATUS_SUCCESS) {
		static const char *modes[] = {"freedive", "gauge", "oc", "ccr", "scr"};
		sb_printf (out, ",\"divemode\":\"%s\"", (unsigned) mode < 5 ? modes[mode] : "oc");
	}

	unsigned int ngases = 0;
	dc_parser_get_field (parser, DC_FIELD_GASMIX_COUNT, 0, &ngases);
	sb_add (out, ",\"gasmixes\":[");
	for (unsigned int i = 0; i < ngases; i++) {
		dc_gasmix_t gas = {0};
		if (dc_parser_get_field (parser, DC_FIELD_GASMIX, i, &gas) != DC_STATUS_SUCCESS)
			continue;
		sb_add (out, i ? ",{\"o2\":" : "{\"o2\":");
		sb_number (out, gas.oxygen);
		sb_add (out, ",\"he\":");
		sb_number (out, gas.helium);
		sb_add (out, "}");
	}
	sb_add (out, "]");

	unsigned int ntanks = 0;
	dc_parser_get_field (parser, DC_FIELD_TANK_COUNT, 0, &ntanks);
	sb_add (out, ",\"tanks\":[");
	for (unsigned int i = 0; i < ntanks && i < MAX_TANKS; i++) {
		dc_tank_t tank = {0};
		if (dc_parser_get_field (parser, DC_FIELD_TANK, i, &tank) != DC_STATUS_SUCCESS)
			continue;
		sb_add (out, i ? ",{" : "{");
		sb_add (out, "\"volume\":"); sb_number (out, tank.type == DC_TANKVOLUME_NONE ? NAN : tank.volume);
		sb_add (out, ",\"workPressure\":"); sb_number (out, tank.workpressure > 0 ? tank.workpressure : NAN);
		sb_add (out, ",\"begin\":"); sb_number (out, tank.beginpressure > 0 ? tank.beginpressure : NAN);
		sb_add (out, ",\"end\":"); sb_number (out, tank.endpressure > 0 ? tank.endpressure : NAN);
		if (tank.gasmix != DC_GASMIX_UNKNOWN)
			sb_printf (out, ",\"gasmix\":%u", tank.gasmix);
		sb_add (out, "}");
	}
	sb_add (out, "]");

	sb_add (out, ",\"samples\":[");
	sample_state_t st;
	memset (&st, 0, sizeof (st));
	st.out = out;
	dc_status_t rc = dc_parser_samples_foreach (parser, sample_cb, &st);
	flush_sample (&st);
	sb_add (out, "]");

	sb_printf (out, ",\"rawSize\":%u,\"raw\":", size);
	sb_base64 (out, data, size);
	sb_add (out, "}");

	return rc == DC_STATUS_SUCCESS;
}

/* ---------------------------------------------------------------- JNI plumbing */

typedef struct {
	JNIEnv *env;
	jobject io;
	jobject listener;
	jmethodID io_configure, io_read, io_write, io_purge, io_set_dtr, io_set_rts, io_available;
	jmethodID on_progress, on_devinfo, on_dive, is_cancelled;
	int timeout;
	dc_device_t *device;
	dc_context_t *context;
	unsigned int dives;
	unsigned int failed;
	int devinfo_seen;
	unsigned int model, firmware, serial;
} session_t;

static int jni_exception (JNIEnv *env)
{
	if ((*env)->ExceptionCheck (env)) {
		(*env)->ExceptionDescribe (env);
		(*env)->ExceptionClear (env);
		return 1;
	}
	return 0;
}

static dc_status_t io_set_timeout (void *userdata, int timeout)
{
	((session_t *) userdata)->timeout = timeout;
	return DC_STATUS_SUCCESS;
}

static dc_status_t io_configure (void *userdata, unsigned int baudrate, unsigned int databits, dc_parity_t parity, dc_stopbits_t stopbits, dc_flowcontrol_t flowcontrol)
{
	session_t *s = (session_t *) userdata;
	jboolean ok = (*s->env)->CallBooleanMethod (s->env, s->io, s->io_configure, (jint) baudrate, (jint) databits, (jint) parity, (jint) stopbits, (jint) flowcontrol);
	return jni_exception (s->env) || !ok ? DC_STATUS_IO : DC_STATUS_SUCCESS;
}

static dc_status_t io_read (void *userdata, void *data, size_t size, size_t *actual)
{
	session_t *s = (session_t *) userdata;
	jbyteArray array = (*s->env)->NewByteArray (s->env, (jsize) size);
	if (array == NULL)
		return DC_STATUS_NOMEMORY;
	jint n = (*s->env)->CallIntMethod (s->env, s->io, s->io_read, array, (jint) size, (jint) s->timeout);
	if (jni_exception (s->env) || n < 0) {
		(*s->env)->DeleteLocalRef (s->env, array);
		if (actual) *actual = 0;
		return DC_STATUS_IO;
	}
	if (n > 0)
		(*s->env)->GetByteArrayRegion (s->env, array, 0, n, (jbyte *) data);
	(*s->env)->DeleteLocalRef (s->env, array);
	if (actual)
		*actual = (size_t) n;
	return (size_t) n == size ? DC_STATUS_SUCCESS : DC_STATUS_TIMEOUT;
}

static dc_status_t io_write (void *userdata, const void *data, size_t size, size_t *actual)
{
	session_t *s = (session_t *) userdata;
	jbyteArray array = (*s->env)->NewByteArray (s->env, (jsize) size);
	if (array == NULL)
		return DC_STATUS_NOMEMORY;
	(*s->env)->SetByteArrayRegion (s->env, array, 0, (jsize) size, (const jbyte *) data);
	jint n = (*s->env)->CallIntMethod (s->env, s->io, s->io_write, array, (jint) size, (jint) (s->timeout > 0 ? s->timeout : 5000));
	(*s->env)->DeleteLocalRef (s->env, array);
	if (jni_exception (s->env) || n < 0) {
		if (actual) *actual = 0;
		return DC_STATUS_IO;
	}
	if (actual)
		*actual = (size_t) n;
	return (size_t) n == size ? DC_STATUS_SUCCESS : DC_STATUS_TIMEOUT;
}

static dc_status_t io_purge (void *userdata, dc_direction_t direction)
{
	session_t *s = (session_t *) userdata;
	jboolean ok = (*s->env)->CallBooleanMethod (s->env, s->io, s->io_purge, (jint) direction);
	return jni_exception (s->env) || !ok ? DC_STATUS_IO : DC_STATUS_SUCCESS;
}

static dc_status_t io_set_dtr (void *userdata, unsigned int value)
{
	session_t *s = (session_t *) userdata;
	jboolean ok = (*s->env)->CallBooleanMethod (s->env, s->io, s->io_set_dtr, (jboolean) (value != 0));
	return jni_exception (s->env) || !ok ? DC_STATUS_IO : DC_STATUS_SUCCESS;
}

static dc_status_t io_set_rts (void *userdata, unsigned int value)
{
	session_t *s = (session_t *) userdata;
	jboolean ok = (*s->env)->CallBooleanMethod (s->env, s->io, s->io_set_rts, (jboolean) (value != 0));
	return jni_exception (s->env) || !ok ? DC_STATUS_IO : DC_STATUS_SUCCESS;
}

static dc_status_t io_get_available (void *userdata, size_t *value)
{
	session_t *s = (session_t *) userdata;
	jint n = (*s->env)->CallIntMethod (s->env, s->io, s->io_available);
	if (jni_exception (s->env) || n < 0)
		return DC_STATUS_IO;
	*value = (size_t) n;
	return DC_STATUS_SUCCESS;
}

static dc_status_t io_sleep (void *userdata, unsigned int milliseconds)
{
	(void) userdata;
	struct timespec ts = {milliseconds / 1000, (long) (milliseconds % 1000) * 1000000L};
	nanosleep (&ts, NULL);
	return DC_STATUS_SUCCESS;
}

static int cancel_cb (void *userdata)
{
	session_t *s = (session_t *) userdata;
	jboolean cancelled = (*s->env)->CallBooleanMethod (s->env, s->listener, s->is_cancelled);
	return jni_exception (s->env) ? 1 : cancelled;
}

static void event_cb (dc_device_t *device, dc_event_type_t event, const void *data, void *userdata)
{
	session_t *s = (session_t *) userdata;
	JNIEnv *env = s->env;

	if (event == DC_EVENT_PROGRESS) {
		const dc_event_progress_t *p = (const dc_event_progress_t *) data;
		(*env)->CallVoidMethod (env, s->listener, s->on_progress, (jint) p->current, (jint) p->maximum);
		jni_exception (env);
	} else if (event == DC_EVENT_DEVINFO) {
		const dc_event_devinfo_t *info = (const dc_event_devinfo_t *) data;
		s->devinfo_seen = 1;
		s->model = info->model;
		s->firmware = info->firmware;
		s->serial = info->serial;
		/* Kotlin answers with the stored fingerprint for this serial number (or null)
		 * so only dives newer than the last download are transferred. */
		jstring fp = (jstring) (*env)->CallObjectMethod (env, s->listener, s->on_devinfo, (jint) info->model, (jint) info->firmware, (jlong) info->serial);
		if (!jni_exception (env) && fp != NULL) {
			const char *hex = (*env)->GetStringUTFChars (env, fp, NULL);
			size_t len = strlen (hex) / 2;
			unsigned char bytes[64];
			if (len > 0 && len <= sizeof (bytes)) {
				for (size_t i = 0; i < len; i++) {
					unsigned int b = 0;
					sscanf (hex + 2 * i, "%2x", &b);
					bytes[i] = (unsigned char) b;
				}
				dc_device_set_fingerprint (device, bytes, (unsigned int) len);
			}
			(*env)->ReleaseStringUTFChars (env, fp, hex);
			(*env)->DeleteLocalRef (env, fp);
		}
	}
}

static void emit_dive (session_t *s, sb_t *json)
{
	jstring str = (*s->env)->NewStringUTF (s->env, json->buf);
	(*s->env)->CallVoidMethod (s->env, s->listener, s->on_dive, str);
	jni_exception (s->env);
	(*s->env)->DeleteLocalRef (s->env, str);
}

static int dive_cb (const unsigned char *data, unsigned int size, const unsigned char *fingerprint, unsigned int fsize, void *userdata)
{
	session_t *s = (session_t *) userdata;
	dc_parser_t *parser = NULL;
	if (dc_parser_new (&parser, s->device, data, size) != DC_STATUS_SUCCESS) {
		s->failed++;
		return 1;
	}
	sb_t json = {0};
	if (dive_to_json (&json, parser, data, size, fingerprint, fsize))
		s->dives++;
	else
		s->failed++; /* still emitted: header fields and raw bytes are usable */
	emit_dive (s, &json);
	free (json.buf);
	dc_parser_destroy (parser);
	return 1;
}

static int bind_methods (JNIEnv *env, session_t *s)
{
	jclass io = (*env)->GetObjectClass (env, s->io);
	jclass listener = (*env)->GetObjectClass (env, s->listener);
	s->io_configure = (*env)->GetMethodID (env, io, "configure", "(IIIII)Z");
	s->io_read = (*env)->GetMethodID (env, io, "read", "([BII)I");
	s->io_write = (*env)->GetMethodID (env, io, "write", "([BII)I");
	s->io_purge = (*env)->GetMethodID (env, io, "purge", "(I)Z");
	s->io_set_dtr = (*env)->GetMethodID (env, io, "setDtr", "(Z)Z");
	s->io_set_rts = (*env)->GetMethodID (env, io, "setRts", "(Z)Z");
	s->io_available = (*env)->GetMethodID (env, io, "available", "()I");
	s->on_progress = (*env)->GetMethodID (env, listener, "onProgress", "(II)V");
	s->on_devinfo = (*env)->GetMethodID (env, listener, "onDeviceInfo", "(IIJ)Ljava/lang/String;");
	s->on_dive = (*env)->GetMethodID (env, listener, "onDive", "(Ljava/lang/String;)V");
	s->is_cancelled = (*env)->GetMethodID (env, listener, "isCancelled", "()Z");
	return !jni_exception (env) && s->io_configure && s->io_read && s->io_write && s->io_purge &&
		s->io_set_dtr && s->io_set_rts && s->io_available && s->on_progress && s->on_devinfo &&
		s->on_dive && s->is_cancelled;
}

static jstring result_json (JNIEnv *env, dc_status_t status, const char *message, session_t *s, logbuf_t *log)
{
	sb_t out = {0};
	sb_printf (&out, "{\"ok\":%s,\"status\":", status == DC_STATUS_SUCCESS ? "true" : "false");
	sb_json_string (&out, status_name (status));
	sb_add (&out, ",\"message\":");
	sb_json_string (&out, message ? message : "");
	if (s) {
		sb_printf (&out, ",\"dives\":%u,\"failed\":%u", s->dives, s->failed);
		if (s->devinfo_seen)
			sb_printf (&out, ",\"device\":{\"model\":%u,\"firmware\":%u,\"serial\":%u}", s->model, s->firmware, s->serial);
	}
	sb_add (&out, ",\"log\":");
	sb_json_string (&out, log && log->text.buf ? log->text.buf : "");
	sb_add (&out, "}");
	jstring str = (*env)->NewStringUTF (env, out.buf);
	free (out.buf);
	return str;
}

/* ---------------------------------------------------------------- exported */

JNIEXPORT jstring JNICALL
Java_com_divingos_mobile_dc_NativeDiveComputer_version (JNIEnv *env, jclass clazz)
{
	(void) clazz;
	return (*env)->NewStringUTF (env, dc_version (NULL));
}

/* All dive computers that can be reached over a (USB-)serial link. */
JNIEXPORT jstring JNICALL
Java_com_divingos_mobile_dc_NativeDiveComputer_listComputers (JNIEnv *env, jclass clazz)
{
	(void) clazz;
	sb_t out = {0};
	sb_add (&out, "[");
	dc_iterator_t *iterator = NULL;
	dc_descriptor_t *descriptor = NULL;
	int first = 1;
	if (dc_descriptor_iterator_new (&iterator, NULL) == DC_STATUS_SUCCESS) {
		while (dc_iterator_next (iterator, &descriptor) == DC_STATUS_SUCCESS) {
			unsigned int transports = dc_descriptor_get_transports (descriptor);
			if (transports & DC_TRANSPORT_SERIAL) {
				sb_add (&out, first ? "{\"vendor\":" : ",{\"vendor\":");
				sb_json_string (&out, dc_descriptor_get_vendor (descriptor));
				sb_add (&out, ",\"product\":");
				sb_json_string (&out, dc_descriptor_get_product (descriptor));
				sb_printf (&out, ",\"model\":%u,\"transports\":%u}", dc_descriptor_get_model (descriptor), transports);
				first = 0;
			}
			dc_descriptor_free (descriptor);
		}
		dc_iterator_free (iterator);
	}
	sb_add (&out, "]");
	jstring str = (*env)->NewStringUTF (env, out.buf);
	free (out.buf);
	return str;
}

JNIEXPORT jstring JNICALL
Java_com_divingos_mobile_dc_NativeDiveComputer_download (JNIEnv *env, jclass clazz, jstring jvendor, jstring jproduct, jobject io, jobject listener, jboolean verbose)
{
	(void) clazz;
	logbuf_t log = {{0}, 0};
	session_t s = {0};
	s.env = env;
	s.io = io;
	s.listener = listener;
	s.timeout = 5000;

	if (!bind_methods (env, &s))
		return result_json (env, DC_STATUS_INVALIDARGS, "Internal error: Kotlin interface mismatch.", NULL, NULL);

	const char *vendor = (*env)->GetStringUTFChars (env, jvendor, NULL);
	const char *product = (*env)->GetStringUTFChars (env, jproduct, NULL);
	dc_descriptor_t *descriptor = find_descriptor (vendor, product);
	(*env)->ReleaseStringUTFChars (env, jvendor, vendor);
	(*env)->ReleaseStringUTFChars (env, jproduct, product);
	if (descriptor == NULL)
		return result_json (env, DC_STATUS_UNSUPPORTED, "This dive computer is not supported.", NULL, NULL);

	dc_status_t rc;
	const char *message = NULL;
	dc_iostream_t *iostream = NULL;
	dc_context_t *context = new_context (&log, verbose);
	s.context = context;

	dc_custom_cbs_t cbs = {0};
	cbs.set_timeout = io_set_timeout;
	cbs.set_dtr = io_set_dtr;
	cbs.set_rts = io_set_rts;
	cbs.get_available = io_get_available;
	cbs.configure = io_configure;
	cbs.read = io_read;
	cbs.write = io_write;
	cbs.purge = io_purge;
	cbs.sleep = io_sleep;

	rc = dc_custom_open (&iostream, context, DC_TRANSPORT_SERIAL, &cbs, &s);
	if (rc != DC_STATUS_SUCCESS) {
		message = "Could not open the serial link.";
		goto done;
	}

	rc = dc_device_open (&s.device, context, descriptor, iostream);
	if (rc != DC_STATUS_SUCCESS) {
		message = "Could not connect to the dive computer. Check it is seated in the cradle and awake.";
		goto done;
	}

	dc_device_set_cancel (s.device, cancel_cb, &s);
	dc_device_set_events (s.device, DC_EVENT_PROGRESS | DC_EVENT_DEVINFO | DC_EVENT_CLOCK, event_cb, &s);

	rc = dc_device_foreach (s.device, dive_cb, &s);
	if (rc != DC_STATUS_SUCCESS)
		message = rc == DC_STATUS_CANCELLED ? "Download cancelled." : "The download was interrupted.";

done:
	if (s.device)
		dc_device_close (s.device);
	if (iostream)
		dc_iostream_close (iostream);
	jstring result = result_json (env, rc, message, &s, &log);
	dc_descriptor_free (descriptor);
	dc_context_free (context);
	free (log.text.buf);
	return result;
}

/*
 * Parses a raw memory dump (as produced by a full download) without a
 * device — used for testing on an emulator and for re-parsing. Only the
 * Uwatec Smart family's container format (a5 a5 5a 5a markers) is
 * understood here; that is what the Mantis produces.
 */
JNIEXPORT jstring JNICALL
Java_com_divingos_mobile_dc_NativeDiveComputer_parseDump (JNIEnv *env, jclass clazz, jstring jvendor, jstring jproduct, jbyteArray jdata, jlong devtime, jlong systime, jobject listener)
{
	(void) clazz;
	logbuf_t log = {{0}, 0};
	session_t s = {0};
	s.env = env;
	s.listener = listener;
	jclass lc = (*env)->GetObjectClass (env, listener);
	s.on_dive = (*env)->GetMethodID (env, lc, "onDive", "(Ljava/lang/String;)V");
	if (jni_exception (env) || s.on_dive == NULL)
		return result_json (env, DC_STATUS_INVALIDARGS, "Internal error: Kotlin interface mismatch.", NULL, NULL);

	const char *vendor = (*env)->GetStringUTFChars (env, jvendor, NULL);
	const char *product = (*env)->GetStringUTFChars (env, jproduct, NULL);
	dc_descriptor_t *descriptor = find_descriptor (vendor, product);
	(*env)->ReleaseStringUTFChars (env, jvendor, vendor);
	(*env)->ReleaseStringUTFChars (env, jproduct, product);
	if (descriptor == NULL)
		return result_json (env, DC_STATUS_UNSUPPORTED, "This dive computer is not supported.", NULL, NULL);

	dc_context_t *context = new_context (&log, 0);
	jsize size = (*env)->GetArrayLength (env, jdata);
	unsigned char *data = malloc ((size_t) size);
	(*env)->GetByteArrayRegion (env, jdata, 0, size, (jbyte *) data);

	static const unsigned char marker[4] = {0xa5, 0xa5, 0x5a, 0x5a};
	dc_status_t rc = DC_STATUS_SUCCESS;
	unsigned int previous = (unsigned int) size;
	unsigned int current = size >= 4 ? (unsigned int) size - 4 : 0;
	while (current > 0) {
		current--;
		if (memcmp (data + current, marker, 4) != 0)
			continue;
		unsigned int len = data[current + 4] | (data[current + 5] << 8) | (data[current + 6] << 16) | ((unsigned int) data[current + 7] << 24);
		if (current + len > previous) {
			rc = DC_STATUS_DATAFORMAT;
			break;
		}
		dc_parser_t *parser = NULL;
		if (dc_parser_new2 (&parser, context, descriptor, data + current, len) == DC_STATUS_SUCCESS) {
			dc_parser_set_clock (parser, (unsigned int) devtime, (dc_ticks_t) systime);
			sb_t json = {0};
			if (dive_to_json (&json, parser, data + current, len, data + current + 8, 4))
				s.dives++;
			else
				s.failed++;
			emit_dive (&s, &json);
			free (json.buf);
			dc_parser_destroy (parser);
		} else {
			s.failed++;
		}
		previous = current;
		current = current >= 4 ? current - 4 : 0;
	}

	jstring result = result_json (env, rc, rc == DC_STATUS_SUCCESS ? NULL : "The dump is damaged.", &s, &log);
	free (data);
	dc_descriptor_free (descriptor);
	dc_context_free (context);
	free (log.text.buf);
	return result;
}
