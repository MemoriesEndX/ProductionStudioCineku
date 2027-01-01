.PHONY: setup up down restart build logs ps test lint migrate health
setup up down restart build logs ps test lint migrate health:
	node scripts/dev.mjs $@
