#!/usr/bin/env python3
"""Static contract checks. Requires Python 3 and jsonschema. Not an HTTP test."""
import json
import re
from pathlib import Path
from jsonschema import Draft202012Validator, FormatChecker, ValidationError

spec = json.loads((Path(__file__).parent / "agentsandbox-openapi.json").read_text())
schemas = spec["components"]["schemas"]
for name, schema in schemas.items():
	Draft202012Validator.check_schema(schema)

def verify_refs(value):
	if isinstance(value, dict):
		if "$ref" in value:
			ref = value["$ref"]
			assert ref.startswith("#/"), ref
			target = spec
			for key in ref[2:].split("/"):
				target = target[key.replace("~1", "/").replace("~0", "~")]
		for child in value.values():
			verify_refs(child)
	elif isinstance(value, list):
		for child in value:
			verify_refs(child)

verify_refs(spec)
ids = set()
for route, methods in spec["paths"].items():
	for method, op in methods.items():
		assert op["operationId"] not in ids, op["operationId"]
		ids.add(op["operationId"])
		params = op.get("parameters", [])
		assert set(re.findall(r"\{([^}]+)\}", route)) == {
			p["name"] for p in params if p["in"] == "path" and p["required"]
		}, (route, method)
		if route not in ("/health", "/v1/info"):
			assert any(p["name"] == "X-Provider-Instance-ID" and p["required"] for p in params)
		if method == "head":
			assert all("content" not in r for r in op["responses"].values())
		assert all(r.get("description") for r in op["responses"].values())
		assert any(code.startswith("2") for code in op["responses"])

def validate(name, value):
	Draft202012Validator(
		{"$ref": "#/components/schemas/" + name, "components": spec["components"]},
		format_checker=FormatChecker(),
	).validate(value)

examples = 0
for name, schema in schemas.items():
	for example in schema.get("examples", []):
		validate(name, example)
		examples += 1
invalid = [
	("UploadCreate", {"path": "input/a", "length_bytes": 1, "sha256": "0"*64,
		"create_only": True, "target_etag": '"rev"'}),
	("ExecutionCreate", {"command": []}),
	("ArtifactCreate", {"path": "work/report.pdf", "expected_etag": '"rev"'}),
	("WorkspaceCreate", {"environment_id": "runtime"}),
	("WorkspaceCreate", {"unknown": "should reject"}),
]
for name, value in invalid:
	try:
		validate(name, value)
	except ValidationError:
		continue
	raise AssertionError((name, value))

print(f"OK: {len(spec['paths'])} paths, {len(ids)} unique operations, {len(schemas)} JSON schemas, "
	f"{examples} valid examples, {len(invalid)} rejected requests. References, path parameters, "
	"instance ID headers, HEAD response bodies checked.")
print("No OpenAPI metaschema validation, live HTTP, PHP, Docker or BASE3 UI acceptance implied.")
