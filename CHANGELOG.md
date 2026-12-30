## [4.2.3](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v4.2.2...v4.2.3) (2026-12-30)

### Bug Fixes

* **panel:** keep separators between view buttons ([#109](https://github.com/grommasdietz/kirby-blueprint-areas/issues/109)) ([31f2bed](https://github.com/grommasdietz/kirby-blueprint-areas/commit/31f2bed37b147a6fef88110353956ff7311cd95b))

## [4.2.2](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v4.2.1...v4.2.2) (2026-12-18)

### Bug Fixes

* close a preview into the area it was opened from ([#101](https://github.com/grommasdietz/kirby-blueprint-areas/issues/101)) ([396b9dc](https://github.com/grommasdietz/kirby-blueprint-areas/commit/396b9dc7e35a4afbeb0fbc9c2377f2e3deb2ca77))

## [4.2.1](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v4.2.0...v4.2.1) (2026-12-12)

### Bug Fixes

* keep custom links and redirects inside the area ([df6fc54](https://github.com/grommasdietz/kirby-blueprint-areas/commit/df6fc54ae0ec348ac3ae56ec47d3fe981df44ed7))

# [4.2.0](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v4.1.0...v4.2.0) (2026-12-11)

### Bug Fixes

* **fields:** update field types and format strings ([205349f](https://github.com/grommasdietz/kirby-blueprint-areas/commit/205349fda8625fe485a5ecad41c9b291a99483bd))
* **playground:** align with latest blueprint conventions ([1ae5f8f](https://github.com/grommasdietz/kirby-blueprint-areas/commit/1ae5f8fa7367954744a05ed969b7e876b403bef8))
* **playground:** keep the legacy pages section in the fields area ([d9f4ba4](https://github.com/grommasdietz/kirby-blueprint-areas/commit/d9f4ba4e005549c5912c03eeda63a24a2ea9be98))

### Features

* open subpages inside the area with the open option ([5f98ac0](https://github.com/grommasdietz/kirby-blueprint-areas/commit/5f98ac07f23a84d9839b8dcbc1870e7f7d726c42))
* route field dialogs and drawers through areas ([3acfdd0](https://github.com/grommasdietz/kirby-blueprint-areas/commit/3acfdd07cd7bb7d70e373c2198612991f2ca9c87))
* take the menu icon from the area's page ([0ab6f1d](https://github.com/grommasdietz/kirby-blueprint-areas/commit/0ab6f1d72eb0416ef6bf4ce62d8165fea36198b4))

# [4.1.0](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v4.0.2...v4.1.0) (2026-12-01)

### Features

* protect areas and fields with sudo in their blueprint ([937e0e9](https://github.com/grommasdietz/kirby-blueprint-areas/commit/937e0e96ab481f24341495dd73cafb4bd56cd5d4))

## [4.0.2](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v4.0.1...v4.0.2) (2026-11-29)


### Bug Fixes

* **release:** keep the compatibility suite config out of the archive ([de7e9bc](https://github.com/grommasdietz/kirby-blueprint-areas/commit/de7e9bca2d25448c0059fafcdeef7077d0cf82c0))

## [4.0.1](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v4.0.0...v4.0.1) (2026-11-26)


### Bug Fixes

* align the playground fields area ([40f65b7](https://github.com/grommasdietz/kirby-blueprint-areas/commit/40f65b70bdae2860485d789f2ba6bdebca0d778b))

# [4.0.0](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v3.1.0...v4.0.0) (2026-11-24)


* feat!: migrate Blueprint Areas to Kirby 6 ([be61ca4](https://github.com/grommasdietz/kirby-blueprint-areas/commit/be61ca4a2392f357122307228fd3ddc376e92fd9))
* feat!: prepare Kirby 6 compatibility ([#73](https://github.com/grommasdietz/kirby-blueprint-areas/issues/73)) ([4c95bda](https://github.com/grommasdietz/kirby-blueprint-areas/commit/4c95bda55580e0fa101a296a8e543d24bb2ac823))
* feat(permissions)!: decide area access by the native access permission ([93f0ff4](https://github.com/grommasdietz/kirby-blueprint-areas/commit/93f0ff44c909cbee101959bf5efba0ee2654c0a0))


### Bug Fixes

* open the native Kirby 6 live editor from areas ([7583314](https://github.com/grommasdietz/kirby-blueprint-areas/commit/75833144b4a23a2a55b7d3719c811b82d50fe97a))
* **panel:** preserve trusted field help in area layouts ([6c23244](https://github.com/grommasdietz/kirby-blueprint-areas/commit/6c23244f8d66dd837850e8d22bb41f349502063d))
* **permissions:** use Kirby 6 model guards ([797f4fd](https://github.com/grommasdietz/kirby-blueprint-areas/commit/797f4fd3fe34b0e08799c8d26d4831eebcd522db))


### BREAKING CHANGES

* role rules no longer match an area's unprefixed ID when
panel.areaPrefix is set. The areas permission category is deprecated in
favor of access.

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
* This preview requires Kirby 6 and PHP 8.3. Kirby 5 remains on main.
* Requires Kirby 6 and PHP 8.3.
Custom sections must migrate to native fields with unique names in each blueprint.

# [3.1.0](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v3.0.2...v3.1.0) (2026-11-02)


### Bug Fixes

* **blueprints:** cover plugin discovery edge cases ([0c3aaa4](https://github.com/grommasdietz/kirby-blueprint-areas/commit/0c3aaa4c125d4d41178a631063124e8d9594c2a0))


### Features

* **blueprints:** discover area blueprints registered by plugins ([e6a26eb](https://github.com/grommasdietz/kirby-blueprint-areas/commit/e6a26ebb3f50681e255e5eb11b254563370ae019))

## [3.0.2](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v3.0.1...v3.0.2) (2026-11-02)


### Bug Fixes

* **ci:** retain queued dependency merge jobs ([cf21a52](https://github.com/grommasdietz/kirby-blueprint-areas/commit/cf21a52231d32191a419cbb944545ef1b90c5f97))

## [3.0.1](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v3.0.0...v3.0.1) (2026-10-28)


### Bug Fixes

* **panel:** defer area badge requests until sign-in ([236cd07](https://github.com/grommasdietz/kirby-blueprint-areas/commit/236cd0732738a0d4e9eb2b6f7e457fe3c7dd9c46))

# [3.0.0](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v2.0.0...v3.0.0) (2026-10-16)


* chore!: require Kirby 5.6 or newer ([ba29b36](https://github.com/grommasdietz/kirby-blueprint-areas/commit/ba29b36db9793602f3e030175dfa4ede5db726b9))


### BREAKING CHANGES

* Kirby versions before 5.6.0 are no longer supported. Composer
constraints, playground metadata, documentation and the compatibility matrix now use the
same minimum.

# [2.0.0](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.1.0...v2.0.0) (2026-07-22)


* feat!: require Kirby 5.5.2 or later ([369398a](https://github.com/grommasdietz/kirby-blueprint-areas/commit/369398a6330ec006f0a6d11f8cb3e92dc30e6c41))


### Bug Fixes

* **release:** synchronize playground path package version ([e768c06](https://github.com/grommasdietz/kirby-blueprint-areas/commit/e768c06c96cbbb5716bf8b21db9e4b93d03caba8))


### Features

* harden scoped persistence, access control and playground coverage ([4b2195a](https://github.com/grommasdietz/kirby-blueprint-areas/commit/4b2195ad1ea8e4c0306df09fc17a526cf968e6e2))


### BREAKING CHANGES

* Kirby versions before 5.5.2 are no longer supported.

# [1.1.0](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.9...v1.1.0) (2026-07-06)


### Features

* **permissions:** support Kirby native area access permissions ([e074243](https://github.com/grommasdietz/kirby-blueprint-areas/commit/e074243ee5c1761f267e14d7c4fe9655f45da24f))

## [1.0.9](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.8...v1.0.9) (2026-06-19)


### Bug Fixes

* avoid warming translations during area registration ([6f613c1](https://github.com/grommasdietz/kirby-blueprint-areas/commit/6f613c1e3b86cc390fd39a31953da4888c9237c2)), closes [#61](https://github.com/grommasdietz/kirby-blueprint-areas/issues/61)

## [1.0.8](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.7...v1.0.8) (2026-05-12)


### Bug Fixes

* **ci:** track plugins dir for psalm path resolution ([050dc86](https://github.com/grommasdietz/kirby-blueprint-areas/commit/050dc86085f6efde07c38874aed41e16a0d95e03))

## [1.0.7](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.6...v1.0.7) (2026-05-12)


### Bug Fixes

* **playground:** align site title and home page content ([46a5607](https://github.com/grommasdietz/kirby-blueprint-areas/commit/46a560700d9caa864fd909df7072352d4a2f5b5e))

## [1.0.6](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.5...v1.0.6) (2026-05-12)


### Bug Fixes

* **deps:** update config.platform to 8.3.16 and regenerate composer.lock ([58ec9d7](https://github.com/grommasdietz/kirby-blueprint-areas/commit/58ec9d7f891eb59ce30c5f40cd42b44382c48dc1))

## [1.0.5](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.4...v1.0.5) (2026-03-11)


### Bug Fixes

* **core:** align plugin handle with Kirby Directory slug ([7da51d3](https://github.com/grommasdietz/kirby-blueprint-areas/commit/7da51d32ca69b9fbfa44af750996f5264c853032))

## [1.0.4](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.3...v1.0.4) (2026-02-25)


### Bug Fixes

* **test:** use renamed test environment namespace ([eb32b0e](https://github.com/grommasdietz/kirby-blueprint-areas/commit/eb32b0e0881c58f38e932b2c5e91677a76a67880))

## [1.0.3](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.2...v1.0.3) (2026-02-05)


### Bug Fixes

* **blueprints:** modelForArea return type -> use ModelWithContent and remove docblock ([adddd67](https://github.com/grommasdietz/kirby-blueprint-areas/commit/adddd67d630efe720def8ffb6aa301319d7ddda2))
* **psalm:** suppress InvalidReturnType in psalm.xml.dist ([269d7ab](https://github.com/grommasdietz/kirby-blueprint-areas/commit/269d7ab8e087698798cad0cbaa4d9ba95ccc382d))
* **test:** handle last-admin deletion and update passwords instead of recreate ([a24ffda](https://github.com/grommasdietz/kirby-blueprint-areas/commit/a24ffdae66636359547537d7f6e7d0957aca4811))

## [1.0.2](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.1...v1.0.2) (2026-02-04)


### Bug Fixes

* **access:** allow read-only access without write permission ([ec934bb](https://github.com/grommasdietz/kirby-blueprint-areas/commit/ec934bbf88eb800e617f78917de3407f27110638))

## [1.0.1](https://github.com/grommasdietz/kirby-blueprint-areas/compare/v1.0.0...v1.0.1) (2026-02-03)


### Bug Fixes

* **panel:** prevent stale locks ([0d9577b](https://github.com/grommasdietz/kirby-blueprint-areas/commit/0d9577b2457410e6dcca72f8c6d7a266349d414a))

# 1.0.0 (2026-02-03)


### Features

* initial release ([16dc432](https://github.com/grommasdietz/kirby-blueprint-areas/commit/16dc4328db7c70cbbd2d4e11795be3bb19be76f1))
