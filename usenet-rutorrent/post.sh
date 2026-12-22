#!/bin/sh

set -u

task_dir=$1
nyuu_bin=$2
nyuu_config=$3
source_path=$4
nzb_path=$5
groups=$6
comment=$7
par2_enabled=$8
parpar_bin=$9
par2_redundancy=${10}
par2_slice_size=${11}
par2_memory=${12}

par2_dir="${task_dir}/par2"
task_nzb="${task_dir}/result.nzb"
nzb_base=$(basename "${nzb_path}" .nzb)

cleanup() {
  if [ "${par2_enabled}" = "1" ]; then
    rm -rf "${par2_dir}"
  fi
}
trap cleanup 0

if [ "${par2_enabled}" = "1" ]; then
  echo "Generating PAR2 recovery files..."
  mkdir -p "${par2_dir}" || exit 1
  "${parpar_bin}" \
    -s "${par2_slice_size}" \
    -r "${par2_redundancy}" \
    -m "${par2_memory}" \
    -R \
    -o "${par2_dir}/${nzb_base}" \
    "${source_path}" 2>&1 || exit 1
fi

set -- \
  --config "${nyuu_config}" \
  --subdirs keep \
  --group-files \
  --progress log:15s \
  --log-time \
  --nzb-del-incomplete \
  --overwrite \
  --nzb-title "${comment}" \
  --out "${nzb_path}"

if [ -n "${groups}" ]; then
  set -- "$@" --groups "${groups}"
fi
if [ -n "${comment}" ]; then
  set -- "$@" --comment "${comment}"
fi

echo "Posting to Usenet..."
if [ "${par2_enabled}" = "1" ]; then
  "${nyuu_bin}" "$@" "${source_path}" "${par2_dir}" 2>&1
else
  "${nyuu_bin}" "$@" "${source_path}" 2>&1
fi
rc=$?

if [ ${rc} -eq 0 ]; then
  if [ "${nzb_path}" != "${task_nzb}" ]; then
    cp -f "${nzb_path}" "${task_nzb}" || rc=1
  fi
  chmod a+r "${nzb_path}" "${task_nzb}" 2>/dev/null || true
fi

exit ${rc}
