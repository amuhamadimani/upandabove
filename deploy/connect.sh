# Shared by the push scripts (read with ".", not run). One sign-in serves every step, and the
# connection is closed when the script ends.
SERVER=${1:?Usage: $0 user@server}
APP_DIR=upandabove
SSH="ssh -o ControlMaster=auto -o ControlPath=$HOME/.ssh/upandabove-%C -o ControlPersist=60"
disconnect() { $SSH -O exit "$SERVER" 2>/dev/null || true; }
