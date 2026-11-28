#!/usr/bin/env bash
# The origin-pull certificate of D-146 (ENVIRONMENTS ENV-23 and section 16;
# OPERATIONS_RUNBOOK RB-14 parts B and C). Cloudflare's per-hostname
# authenticated origin pulls take a leaf certificate and refuse a root CA, and
# the proxy trusts the CA that issued it. The operator runs this on his own
# machine, where no AI agent session watches, never on the server.
#
# Usage: bash scripts/operations/ingress/origin-pull-certificate.sh make <empty folder>
#        bash scripts/operations/ingress/origin-pull-certificate.sh check <folder>
#
# make writes into the empty folder, mode 700:
#   ca.pem    the dedicated trust CA: self-signed, CA:TRUE with path length 0,
#             key usage keyCertSign and cRLSign. Public. It goes to the proxy
#             as bantukasir-aop-ca.pem, the CA file of the TLS option.
#   leaf.pem  the client leaf certificate that Cloudflare presents: CA:FALSE,
#             key usage digitalSignature, extended key usage clientAuth,
#             issued by ca.pem, valid 730 days, ending before ca.pem.
#   leaf.key  its private key, uploaded to Cloudflare with leaf.pem and then
#             deleted (RB-14 step C.2).
# The CA's private key signs the leaf once and is deleted before make ends: a
# renewal makes a new CA and a new leaf (ENVIRONMENTS section 16). make then
# runs check.
#
# check proves, on ca.pem, leaf.pem and leaf.key: the basic constraints of
# both; the key usages; the client authentication purpose; the chain from the
# leaf to the CA; that the leaf is not self-signed; that the key matches the
# leaf; that no CA key is left; and the validity. It prints
# "ORIGIN PULL CERTIFICATE OK" with both expiry dates, or "FAIL <reason>".
#
# Exit codes: 0 OK; 1 a check failed; 2 usage.

set -euo pipefail

LEAF_DAYS=730
CA_DAYS=760

fail() { echo "FAIL $1"; exit 1; }
usage() { echo "USAGE origin-pull-certificate.sh make|check <folder>"; exit 2; }

[ "$#" -eq 2 ] || usage
mode=$1
folder=$2
[ "$mode" = make ] || [ "$mode" = check ] || usage

case "$(openssl version 2>/dev/null)" in
    "OpenSSL 3."*) ;;
    *) fail "OpenSSL 3 is required (LibreSSL and older versions lack the checks)" ;;
esac

has() {  # text, expected fragment
    case "$1" in *"$2"*) return 0 ;; *) return 1 ;; esac
}

check() {
    local dir=$1
    for file in ca.pem leaf.pem leaf.key; do
        [ -f "$dir/$file" ] || fail "missing $file"
    done
    [ ! -e "$dir/ca.key" ] || fail "the CA's private key is still present"

    has "$(openssl x509 -in "$dir/leaf.pem" -noout -ext basicConstraints 2>&1)" 'CA:FALSE' \
        || fail "leaf.pem is not a leaf: its basic constraints lack CA:FALSE"
    has "$(openssl x509 -in "$dir/ca.pem" -noout -ext basicConstraints 2>&1)" 'CA:TRUE' \
        || fail "ca.pem is not a CA: its basic constraints lack CA:TRUE"
    has "$(openssl x509 -in "$dir/leaf.pem" -noout -ext keyUsage 2>&1)" 'Digital Signature' \
        || fail "leaf.pem's key usage lacks digitalSignature"
    has "$(openssl x509 -in "$dir/ca.pem" -noout -ext keyUsage 2>&1)" 'Certificate Sign' \
        || fail "ca.pem's key usage lacks keyCertSign"
    has "$(openssl x509 -in "$dir/leaf.pem" -noout -ext extendedKeyUsage 2>&1)" 'TLS Web Client Authentication' \
        || fail "leaf.pem's extended key usage lacks clientAuth"

    [ "$(openssl x509 -in "$dir/leaf.pem" -noout -issuer)" != "issuer=$(openssl x509 -in "$dir/leaf.pem" -noout -subject | sed 's/^subject=//')" ] \
        || fail "leaf.pem is self-signed"
    local verified
    verified=$(openssl verify -CAfile "$dir/ca.pem" -purpose sslclient "$dir/leaf.pem" 2>&1) \
        && has "$verified" 'leaf.pem: OK' \
        || fail "leaf.pem does not chain to ca.pem for client authentication"

    [ "$(openssl x509 -in "$dir/leaf.pem" -noout -pubkey)" = "$(openssl pkey -in "$dir/leaf.key" -pubout 2>/dev/null)" ] \
        || fail "leaf.key does not match leaf.pem"

    openssl x509 -in "$dir/leaf.pem" -noout -checkend 2592000 > /dev/null \
        || fail "leaf.pem expires within 30 days"
    local leaf_end ca_end
    leaf_end=$(openssl x509 -in "$dir/leaf.pem" -noout -enddate | sed 's/^notAfter=//')
    ca_end=$(openssl x509 -in "$dir/ca.pem" -noout -enddate | sed 's/^notAfter=//')
    [ "$(openssl x509 -in "$dir/leaf.pem" -noout -enddate -dateopt iso_8601 | sed 's/^notAfter=//')" \
        \< "$(openssl x509 -in "$dir/ca.pem" -noout -enddate -dateopt iso_8601 | sed 's/^notAfter=//')" ] \
        || fail "leaf.pem outlives ca.pem"

    echo "ORIGIN PULL CERTIFICATE OK leaf until $leaf_end; ca until $ca_end"
}

if [ "$mode" = check ]; then
    [ -d "$folder" ] || fail "no folder $folder"
    check "$folder"
    exit 0
fi

[ -d "$folder" ] || mkdir -p "$folder"
[ -z "$(ls -A "$folder")" ] || fail "the folder is not empty"
chmod 700 "$folder"
umask 077

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

cat > "$work/ca.cnf" <<'EOF'
[req]
prompt = no
distinguished_name = dn
x509_extensions = ca_ext
[dn]
CN = bantukasir-origin-pull-ca
[ca_ext]
basicConstraints = critical, CA:TRUE, pathlen:0
keyUsage = critical, keyCertSign, cRLSign
subjectKeyIdentifier = hash
EOF

cat > "$work/leaf.cnf" <<'EOF'
[req]
prompt = no
distinguished_name = dn
[dn]
CN = bantukasir-origin-pull
[leaf_ext]
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature, keyEncipherment
extendedKeyUsage = clientAuth
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid, issuer
EOF

openssl req -x509 -new -newkey rsa:4096 -nodes -sha256 -days "$CA_DAYS" \
    -config "$work/ca.cnf" -keyout "$work/ca.key" -out "$folder/ca.pem" 2> /dev/null \
    || fail "the CA could not be made"
openssl req -new -newkey rsa:4096 -nodes -sha256 \
    -config "$work/leaf.cnf" -keyout "$folder/leaf.key" -out "$work/leaf.csr" 2> /dev/null \
    || fail "the leaf's request could not be made"
openssl x509 -req -sha256 -days "$LEAF_DAYS" -in "$work/leaf.csr" \
    -CA "$folder/ca.pem" -CAkey "$work/ca.key" -set_serial "0x$(openssl rand -hex 16)" \
    -extfile "$work/leaf.cnf" -extensions leaf_ext -out "$folder/leaf.pem" 2> /dev/null \
    || fail "the leaf could not be signed"

rm -f "$work/ca.key"
check "$folder"
