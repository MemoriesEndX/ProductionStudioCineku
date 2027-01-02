package security

import (
	"crypto/subtle"
	"net/http"
	"strings"
)

const InternalTokenHeader = "X-Cineku-Internal-Token"

// VerifyInternalToken performs constant-time comparison against the configured service secret.
func VerifyInternalToken(expected, provided string) bool {
	expected = strings.TrimSpace(expected)
	provided = strings.TrimSpace(provided)
	if expected == "" || len(expected) != len(provided) {
		return false
	}
	return subtle.ConstantTimeCompare([]byte(expected), []byte(provided)) == 1
}

func RequireInternalAuth(expected string, r *http.Request) bool {
	return VerifyInternalToken(expected, r.Header.Get(InternalTokenHeader))
}
