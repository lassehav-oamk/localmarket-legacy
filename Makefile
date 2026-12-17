commands := build up down provision test seed-small seed-medium seed-large export-db verify-restore reset-test

.PHONY: $(commands)
$(commands):
	sh infrastructure/local.sh $@
