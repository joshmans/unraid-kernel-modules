#!/bin/bash
# Kernel Modules plugin: load every module flagged "load at boot".
# Config format (one per line):  name|enabled(1/0)|params
CONF=/boot/config/plugins/kernelmods/modules.conf
[ -f "$CONF" ] || exit 0
set -f   # params are split on whitespace on purpose; never glob them

rc=0
while IFS='|' read -r name enabled params || [ -n "$name" ]; do
  name=${name//$'\r'/}; enabled=${enabled//$'\r'/}; params=${params//$'\r'/}
  case "$name" in ''|\#*) continue;; esac
  [ "$enabled" = "1" ] || continue
  if ! [[ "$name" =~ ^[A-Za-z0-9_-]+$ ]] || ! [[ "$params" =~ ^[A-Za-z0-9_=,.:+\ -]*$ ]]; then
    logger -t kernelmods "skipping '$name': invalid name or parameters"
    rc=1; continue
  fi
  if out=$(modprobe -- "$name" $params 2>&1); then
    logger -t kernelmods "loaded $name${params:+ ($params)}"
    echo "kernelmods: loaded $name"
  else
    logger -t kernelmods "FAILED to load $name: $out"
    echo "kernelmods: FAILED to load $name: $out"
    rc=1
  fi
done < "$CONF"
exit $rc
