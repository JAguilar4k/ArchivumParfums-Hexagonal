# Publicar la auditoría en el repo del otro equipo

Objetivo: publicar en **`Danna-uma/taller-mecanico-plataforma`** los 6 issues de la auditoría y el PR de corrección de H-01. Lo autoriza Julián (dueño de esta cuenta y colaborador de ese repo). Esta carpeta trae todo lo necesario.

**Antes de empezar**
- Confirma identidad y acceso: `gh auth status` y `gh api repos/Danna-uma/taller-mecanico-plataforma --jq .permissions`. Debe aparecer `push: true` (Julián es colaborador). Si `gh` no está autenticado, detente y repórtalo: no intentes `gh auth login` interactivo.
- No toques `main` ni ajustes del repo ajeno. Solo crea issues y una rama + PR.

## Paso 1 — Crear los 6 issues

`issues-hallazgos.json` es un arreglo de objetos `{ "title": ..., "body": ... }` (6 en total), en el orden en que deben crearse. El primero es H-01 (la agenda).

Para cada objeto, crea un issue en el repo ajeno con ese título y ese cuerpo exactos, sin etiquetas ni asignados. Por ejemplo, en bash con `jq`:

```bash
REPO=Danna-uma/taller-mecanico-plataforma
n=$(jq length issues-hallazgos.json)
for i in $(seq 0 $((n-1))); do
  jq -r ".[$i].title" issues-hallazgos.json > /tmp/t.txt
  jq -r ".[$i].body"  issues-hallazgos.json > /tmp/b.md
  gh issue create --repo "$REPO" --title "$(cat /tmp/t.txt)" --body-file /tmp/b.md
done
```

(En PowerShell, equivalente con `ConvertFrom-Json` y `gh issue create`.)

Guarda la **URL y el número de cada issue**. El número del **primer** issue (H-01, "…ocupar toda la agenda…") se necesita en el Paso 2; llámalo `NUM_H01`.

## Paso 2 — Abrir el PR de corrección de H-01

```bash
REPO=Danna-uma/taller-mecanico-plataforma
git clone https://github.com/$REPO.git taller-fix
cd taller-fix
git checkout -b audit/limite-citas-activas-cliente
# aplica los dos commits (prueba que falla antes, luego el arreglo)
git am ../0001-test.patch ../0002-fix.patch
```

Si `git am` falla por conflicto (el `main` de ellos avanzó), haz `git am --abort` y repórtalo; no fuerces.

Sustituye el marcador `#ISSUE_H01` del cuerpo del PR por el número real (`#NUM_H01`) y abre el PR contra `main`:

```bash
sed "s/#ISSUE_H01/#NUM_H01/" ../pr-body.md > /tmp/pr.md   # reemplaza NUM_H01 por el número
git push -u origin audit/limite-citas-activas-cliente
gh pr create --repo $REPO --base main \
  --head audit/limite-citas-activas-cliente \
  --title "fix(reservas): limitar las citas activas de cada cliente por taller" \
  --body-file /tmp/pr.md
```

## Paso 3 — Reportar

Devuelve, en texto plano:
- Las 6 URLs de los issues (con su número), identificando cuál es H-01.
- La URL del PR de corrección.
- Si `git am` o algún `gh` falló, el error exacto y en qué paso.

No publiques nada más ni cierres/edites otros issues o PR del repo ajeno.
