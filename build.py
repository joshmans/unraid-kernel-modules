#!/usr/bin/env python3
"""Builds kernelmods.plg (self-contained: all files are inlined) from ./src."""
import pathlib, sys

VERSION = "2026.12.28"
root = pathlib.Path(__file__).parent
src = root / "src"
DEST = "/usr/local/emhttp/plugins/kernelmods"

files = [
    ("KernelModules.page", "0644"),
    ("include/exec.php", "0644"),
    ("scripts/apply.sh", "0755"),
    ("README.md", "0644"),
]

parts = []
for rel, mode in files:
    body = (src / rel).read_text()
    if "]]>" in body:
        sys.exit(f"{rel} contains ']]>' which cannot be placed in CDATA")
    parts.append(
        f'<FILE Name="{DEST}/{rel}" Mode="{mode}">\n<INLINE><![CDATA[{body}]]></INLINE>\n</FILE>\n'
    )

plg = f'''<?xml version="1.0" standalone="yes"?>
<!DOCTYPE PLUGIN [
<!ENTITY name "kernelmods">
<!ENTITY author "joshmans">
<!ENTITY github "joshmans/unraid-kernel-modules">
<!ENTITY pluginURL "https://raw.githubusercontent.com/&github;/main/kernelmods.plg">
<!ENTITY version "{VERSION}">
<!ENTITY launch "Utilities/KernelModules">
]>
<PLUGIN name="&name;" author="&author;" version="&version;" launch="&launch;" pluginURL="&pluginURL;" support="https://github.com/&github;/issues" icon="microchip" min="6.12.0">

<CHANGES>
###{VERSION}
- The Plugins page now shows the plugin as Kernel Modules instead of kernelmods.

###2026.12.22a
- Updating now replaces the installed files; before, the old ones kept running until a reboot

###2026.12.22
- Actions are accepted from POST requests only, so a link cannot run the boot script

###2026.12.20b
- Published on GitHub; update checks enabled

###2026.12.20a
- Unload now reports an error for modules that are not loaded or are built in

###2026.12.20
- Initial release: list, add, load, unload and persist optional kernel modules with parameters
</CHANGES>

<FILE Run="/bin/bash">
<INLINE>
# Unraid skips inline files that already exist, so clear the old ones or an update keeps running them
rm -rf /usr/local/emhttp/plugins/kernelmods
mkdir -p /boot/config/plugins/kernelmods
[ -f /boot/config/plugins/kernelmods/modules.conf ] || echo "# Managed by the Kernel Modules plugin: name|load at boot (1/0)|parameters" &gt; /boot/config/plugins/kernelmods/modules.conf
</INLINE>
</FILE>

{"".join(parts)}
<FILE Run="/bin/bash">
<INLINE>
# Load every module flagged "load at boot" (runs at each boot, when plugins are installed)
/usr/local/emhttp/plugins/kernelmods/scripts/apply.sh
echo ""
echo "----------------------------------------------------"
echo " &name; &version; installed."
echo " Settings: Utilities > Kernel Modules"
echo "----------------------------------------------------"
</INLINE>
</FILE>

<FILE Run="/bin/bash" Method="remove">
<INLINE>
# Modules stay loaded and the saved list in /boot/config/plugins/kernelmods is kept.
rm -rf /usr/local/emhttp/plugins/kernelmods
</INLINE>
</FILE>

</PLUGIN>
'''
out = root / "kernelmods.plg"
out.write_text(plg)
print(f"wrote {out} ({len(plg)} bytes)")
