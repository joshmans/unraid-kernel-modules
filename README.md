# Kernel Modules for Unraid

Manage optional kernel drivers from the Unraid web UI (**Utilities → Kernel Modules**).

- Search every module available for the running kernel and add it to a list.
- Per module: **Load at boot** toggle, optional parameters, **Load now**, **Unload**.
- Settings persist on the flash drive in `/boot/config/plugins/kernelmods/modules.conf`
  (`name|load at boot 1/0|parameters`), so they survive reboots and plugin updates.
- Modules flagged for boot are loaded when plugins install at startup, before the array starts.
- Unloading is never forced: a module that is in use, not loaded, or built in is refused with a message.
- Module names and parameters are validated against a strict character set.

A typical use is the EDAC drivers (`sb_edac`, `skx_edac`, `amd64_edac`, ...) that expose
per-DIMM ECC error counters under `/sys/devices/system/edac`, without editing `/boot/config/go`.

## Install

Plugins → Install Plugin, paste:

```
https://raw.githubusercontent.com/joshmans/unraid-kernel-modules/main/kernelmods.plg
```

Requires Unraid 6.12.0 or newer. Removing the plugin leaves loaded modules alone and keeps your saved list.

## Build

`kernelmods.plg` is generated, with every file inlined, from `src/` by `python3 build.py`.
Bump `VERSION` in `build.py` for every change; Unraid skips a same-version install.

## License

MIT
