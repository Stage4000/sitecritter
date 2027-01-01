<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Closed, integrity-pinned public images; never a general image resolver. */
final class BuilderLibraryMedia
{
    public const COVER_LIMIT = 192 * 1024;
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** @var array<string,array{file:string,title:string,sha256:string,cover_sha256?:string,alternative:string}> */
    private const FILES = [
        '/assets/builder-demos/studio-hero.webp' => [
            'file' => 'studio-hero.webp',
            'title' => 'Design studio',
            'sha256' => '500a08eb2a1ba16568d4d832b7171879088f0420c52548ba8eabd96b4ffaf498',
            'alternative' => 'Illustrated green studio with a curved desk, computer, sofa and large window.',
        ],
        '/assets/builder-demos/studio-detail.webp' => [
            'file' => 'studio-detail.webp',
            'title' => 'Swatches and sketches',
            'sha256' => '681ec621417d35bc628d296ba20369f9b5532e2175b2bb1a21e4e08a67ae39dc',
            'alternative' => 'Illustrated desk with fabric swatches, a notebook, color samples and a brass lamp.',
        ],
        '/assets/builder-demos/advisory-hero.webp' => [
            'file' => 'advisory-hero.webp',
            'title' => 'Meeting room',
            'sha256' => 'c0870f40ae4dd4950b6ee95c27cbc0a9a09571f778c44a2e301772d4be8fc42d',
            'alternative' => 'Illustrated meeting room with an oval table, laptop, chairs and blank cards pinned to a blue wall.',
        ],
        '/assets/builder-demos/advisory-detail.webp' => [
            'file' => 'advisory-detail.webp',
            'title' => 'Planning desk',
            'sha256' => '14dad57abbd08cec90b92e9fba074a8902fc5899edb289660eeeaef44a3301cd',
            'alternative' => 'Illustrated open notebook and fountain pen beside tiles showing a target, bar chart and chess knight.',
        ],
        '/assets/builder-demos/table-hero.webp' => [
            'file' => 'table-hero.webp',
            'title' => 'Dining room',
            'sha256' => 'e4504d69848e671f1de5b0e803f96fd0c03c2fbe4e801e95d7e76c6ee9f3b318',
            'alternative' => 'Illustrated terracotta restaurant dining room with round tables, upholstered booths, pendant lights and an arched window.',
        ],
        '/assets/builder-demos/table-detail.webp' => [
            'file' => 'table-detail.webp',
            'title' => 'Roasted vegetables',
            'sha256' => 'da5e368aca1def8c06cdbe9139f4c0ac24fb3ab9f97c72fbfba747003c1a117b',
            'alternative' => 'Illustrated plate of roasted vegetables and herbs on a terracotta table with bowls and an oil jug.',
        ],
        '/assets/builder-demos/stay-hero.webp' => [
            'file' => 'stay-hero.webp',
            'title' => 'Forest cabin',
            'sha256' => '24286f805470b053c0134bb5f29a3939404212f1c919ca22b5779cfd3a53016c',
            'alternative' => 'Illustrated timber cabin with a stone terrace, lit windows and a garden beside a misty forest.',
        ],
        '/assets/builder-demos/stay-detail.webp' => [
            'file' => 'stay-detail.webp',
            'title' => 'Cabin retreat',
            'sha256' => '5d4d951f20b69eb4705d4d44f7c6344adfdb9617cadc2023e9a2f149874ca61e',
            'alternative' => 'Illustrated bedroom with a carved wooden bed, green blanket, armchair and garden-facing window.',
        ],
        '/assets/builder-demos/auto-hero.webp' => [
            'file' => 'auto-hero.webp',
            'title' => 'Service garage',
            'sha256' => '1d4d0192da4a2d2e3d527b53102be97b443161fe7ba65735e9fa87aa4ee0e92e',
            'alternative' => 'Illustrated dark blue car in a workshop with a lift, tool wall and wheeled yellow cabinet.',
        ],
        '/assets/builder-demos/auto-detail.webp' => [
            'file' => 'auto-detail.webp',
            'title' => 'Repair bench',
            'sha256' => 'c256ab822898cb717cc089070bd522f57b1bf3c9c2511236fd244c4c2902256f',
            'alternative' => 'Illustrated workbench with a brake disc, torque wrench, sockets and a portable inspection lamp.',
        ],
        '/assets/builder-demos/supper-hero.webp' => [
            'file' => 'supper-hero.webp',
            'title' => 'Long table',
            'sha256' => '61410fb371315398531f0479103459c413fedcfd4dead0f7a4cd48b17ad6a0c0',
            'cover_sha256' => 'c81694916533aee0ed7134075f07f0d54318bbbf9bacb9bfde4734e3b4f57d70',
            'alternative' => 'A long wooden table set with red linen, candles and wildflowers beside an arched window.',
        ],
        '/assets/builder-demos/supper-detail.webp' => [
            'file' => 'supper-detail.webp',
            'title' => 'Roast fennel',
            'sha256' => '6bee15b6bfdbd890ec706fd73e1efa110c70ff1aedcef64c847b434666ff7b91',
            'cover_sha256' => 'c704940f363022013a1acd21176493102f8dbf96a8f6353328c824db65cd5588',
            'alternative' => 'Caramelized fennel with white beans and salsa verde on a cream stoneware plate.',
        ],
        '/assets/builder-demos/flowers-hero.webp' => [
            'file' => 'flowers-hero.webp',
            'title' => 'Flowers in season',
            'sha256' => '9f2795c122bd10c0c4397e9f9e8c9b92cce7bed0980ed94fa5cb515a6a2b7af0',
            'cover_sha256' => 'e8638a26d4c2c7ddd6dad60735ff1b455ee66627af7b2041672ad82396b27427',
            'alternative' => 'Coral poppies, burgundy ranunculus and pale roses arranged in a low stoneware bowl.',
        ],
        '/assets/builder-demos/flowers-detail.webp' => [
            'file' => 'flowers-detail.webp',
            'title' => 'Ribbon-tied bouquet',
            'sha256' => '803a0e6eb21cddd58f687a5877a0992cae9f654a6ab901ebd911222496641f6e',
            'cover_sha256' => 'a208a6c408cfb123acdbcaf6bc9711a89b0be4d3ae92f1eb1c9894747b4fd569',
            'alternative' => 'A hand-tied posy with flowing wine-red silk ribbons on pink linen.',
        ],
        '/assets/builder-demos/surf-hero.webp' => [
            'file' => 'surf-hero.webp',
            'title' => 'Catching a wave',
            'sha256' => '34921d8e20bb3a38d86ff7f2cd8ab17a6d8b7521b28b08ebd17478e9b50f0d0c',
            'cover_sha256' => '5a11c379c78e12128786f88c46c90fac6f292cb702deff9ccc882ae528bc2c01',
            'alternative' => 'A surfer carrying a yellow board into a breaking turquoise wave.',
        ],
        '/assets/builder-demos/surf-detail.webp' => [
            'file' => 'surf-detail.webp',
            'title' => 'Boards by the beach',
            'sha256' => '56db98a9229a18f7b8c67e16c16dbf59a97d4e58a8b297f035b58ce159c149ca',
            'cover_sha256' => '9ccbaa793cfb3916e916adff339bf322556408e8fde5c51cdc95fc5525811f8e',
            'alternative' => 'Yellow, mint and cream boards in a wooden rack beside the beach.',
        ],
        '/assets/builder-demos/vinyl-hero.webp' => [
            'file' => 'vinyl-hero.webp',
            'title' => 'Record listening room',
            'sha256' => '82095e725a0cde896662c5d2b2ba4f7a1286c0c5c887752293b5702c548246c5',
            'cover_sha256' => 'baf40da148f52a36bdf4e42e7e1cd2ae8c71007bdb68d1aecbb4fd2fff518ca0',
            'alternative' => 'An orange chair between oak speakers in a listening room lined with vinyl records.',
        ],
        '/assets/builder-demos/vinyl-detail.webp' => [
            'file' => 'vinyl-detail.webp',
            'title' => 'Record on a turntable',
            'sha256' => '3a9d001b35748fb434dee7de6ddc73a4133e8d95c789d483ff1aea08d9868e84',
            'cover_sha256' => '8b446579f2dc2558b99f5a61b102d89162b65c9aa346d58dc71789aac976d893',
            'alternative' => 'A silver tonearm playing a record with an orange label on a walnut turntable.',
        ],
        '/assets/builder-demos/bakery-hero.webp' => [
            'file' => 'bakery-hero.webp',
            'title' => 'Rhubarb danishes',
            'sha256' => 'b218d10777582016780f1f83203809c95e31ac91ae6a853fb19f380aa33b369c',
            'cover_sha256' => 'd5b8f3d1bc709b27065b73a43f9c456bc069a51000724a0af15a5d769e47fc7c',
            'alternative' => 'Golden layers of pastry around pink rhubarb and vanilla custard on a baking tray.',
        ],
        '/assets/builder-demos/bakery-detail.webp' => [
            'file' => 'bakery-detail.webp',
            'title' => 'Country sourdough',
            'sha256' => '5365e1e44989bca2a2b53dee7babb7a0848546bc5a5a2f4f9524bb05c0494747',
            'cover_sha256' => 'd23666e4fee840bf5bfa2fdc1b69389716821a2af2f343f07d4c67898af11e7a',
            'alternative' => 'A sliced sourdough loaf with an open crumb on a floured board.',
        ],
        '/assets/builder-demos/pilates-hero.webp' => [
            'file' => 'pilates-hero.webp',
            'title' => 'Mat Pilates',
            'sha256' => '58f1801e61db6baf13841a8a54fec2587cf5e117efb35e148aea20dc0a801bd0',
            'alternative' => 'A woman in blue reaching overhead in a seated side bend on a studio mat.',
        ],
        '/assets/builder-demos/pilates-detail.webp' => [
            'file' => 'pilates-detail.webp',
            'title' => 'Sunlit studio',
            'sha256' => '2cebf139187ed116f374bc5f7d2229e468fcca3200575037745985b8894bd363',
            'cover_sha256' => '2d2c10349f9b5d12e08ddd1cf44a88da3daebd76fd97bb4575de436f7269b13f',
            'alternative' => 'Blue exercise mats, cork blocks and a yellow ball by tall studio windows.',
        ],
        '/assets/builder-demos/gardens-hero.webp' => [
            'file' => 'gardens-hero.webp',
            'title' => 'A garden path',
            'sha256' => 'a0f57ffd706ea4a7074a539895a2c815baa84c0294fc525caa057dca3a2fab47',
            'cover_sha256' => '871cce3b91d322ca6d79f9d36b50e3c467a400536324b5d635c4601063546f08',
            'alternative' => 'Stepping stones through flowering borders leading to a pair of terracotta chairs.',
        ],
        '/assets/builder-demos/gardens-detail.webp' => [
            'file' => 'gardens-detail.webp',
            'title' => 'Planting salvia',
            'sha256' => 'e68d034cc7041410d2c770e71c6f68899232d449dfc5bdd51881ff43875a9bae',
            'cover_sha256' => '0dde7aa3f0f265fcbd2460c250115f06056856bbc03840a2df591641da8727d6',
            'alternative' => 'Gloved hands settling a purple salvia into the soil.',
        ],
        '/assets/builder-demos/portraits-hero.webp' => [
            'file' => 'portraits-hero.webp',
            'title' => 'Gold backdrop',
            'sha256' => '0bf83816d2c50f3fdda9c41daaf1bef683dd536d2fb10eb856fd452e78e5f52f',
            'alternative' => 'A terrier tilting its head in a blue bandana against a yellow backdrop.',
        ],
        '/assets/builder-demos/portraits-detail.webp' => [
            'file' => 'portraits-detail.webp',
            'title' => 'Framed whippet',
            'sha256' => 'c28eb523be74255640e7ed1690cfcb836a9abdfe6b93aebc9b4db7cbd0c4f398',
            'alternative' => 'A framed whippet portrait propped on a shelf beside a blue ball.',
        ],
        '/assets/builder-demos/stoneware-hero.webp' => [
            'file' => 'stoneware-hero.webp',
            'title' => 'Cobalt tableware',
            'sha256' => '08630f722df17fb949140f876498ba21f140d158d2b3b839cfb634d257cd01b2',
            'cover_sha256' => '58793867c751c3d197d18b27c8da2dec10bb848732a7b1b80a819051cd36c5b3',
            'alternative' => 'A blue and white ceramic pitcher, a footed bowl and a mandarin in the sun.',
        ],
        '/assets/builder-demos/courtyard-hero.webp' => [
            'file' => 'courtyard-hero.webp',
            'title' => 'Desert courtyard',
            'sha256' => 'd3f9b923ff993d427d2dffaee3c36000c3205e05d68a1aa66362911b53cb0e61',
            'cover_sha256' => '0c66d4ec045a0c8763cdd6d716042a6ecee04f0ba911b0c299be53717168ac57',
            'alternative' => 'An olive tree shading a terracotta house beside a long, narrow pool.',
        ],
        '/assets/builder-demos/stoneware-detail.webp' => [
            'file' => 'stoneware-detail.webp',
            'title' => 'Potter at the wheel',
            'sha256' => '2945053353b7cba10205fe505b62bd11589ee450338d6e4a74c74a148f83a521',
            'alternative' => 'Clay-covered hands shaping the rim of a bowl on a spinning wheel.',
        ],
        '/assets/builder-demos/courtyard-detail.webp' => [
            'file' => 'courtyard-detail.webp',
            'title' => 'Courtyard living room',
            'sha256' => 'e26626f7b7e480da37df6cdc3c5e789a27678e5ed6ae40152b31d9a0d6144eb2',
            'cover_sha256' => '7d468a9c7c1c468505892dd08f468c1367e6f286e371ef0fcb56e11719898382',
            'alternative' => 'Sliding glass doors open from a sunlit living room to the pool and an olive tree.',
        ],
        '/assets/builder-demos/cloth-stripe.webp' => [
            'file' => 'cloth-stripe.webp',
            'title' => 'Striped linen',
            'sha256' => '7695afbdb1883bb48e4aabd8eaad7e10660cb00edec26d1b557d68479e144d62',
            'cover_sha256' => 'd9979e35545d977d21d8ef573fdd4204512c42a1481a40e85a96728020550082',
            'alternative' => 'Soft folds of chalk linen with bands of indigo and a fringed edge.',
        ],
        '/assets/builder-demos/cloth-check.webp' => [
            'file' => 'cloth-check.webp',
            'title' => 'Checked wool',
            'sha256' => '4cca780bdd2c083fe6afe302196f959867befe2813ed8eb7b6e416f1b8501ce2',
            'cover_sha256' => '3a9f9cae0a3615d7440ec6348119f561c16d7e3f909df4167b29b37610dcd320',
            'alternative' => 'Olive, rust and ochre checks on the rounded arm of a wool chair.',
        ],
        '/assets/builder-demos/cloth-mist.webp' => [
            'file' => 'cloth-mist.webp',
            'title' => 'Sheer curtain',
            'sha256' => '9f879e7153a12be3793db072f6337fb0221dcda52a6553fe88c4971b0451dbc8',
            'cover_sha256' => '4abdb85a89fb065bae98d75fb0a9f8f6e79ba87643fb10ad741c109ea6f43e58',
            'alternative' => 'Daylight and soft leaf shadows passing through an open linen weave.',
        ],
        '/assets/builder-demos/walk-river.webp' => [
            'file' => 'walk-river.webp',
            'title' => 'Riverside path',
            'sha256' => 'a3e42edf8ce7aa931315625a6ed59321028f12b0d9b95aee1e3af79e1c11198a',
            'cover_sha256' => 'a865d8888031118241d29dd45870682f09eb51719063b2f480bbcb1be62e9f4b',
            'alternative' => 'A grassy path beside a willow and a two-arch stone bridge over still water.',
        ],
        '/assets/builder-demos/walk-ridge.webp' => [
            'file' => 'walk-ridge.webp',
            'title' => 'Wooded ridge',
            'sha256' => '4aa4d30e8d5f892f6d46a912c9f0d3dca7ad898da165471ea60b41afb73dc69a',
            'cover_sha256' => '27df31714cbc8712b5ea03cb737042f4049496645c674b623aeda182e21c2075',
            'alternative' => 'A path through sunlit ferns and pines above a valley of green fields.',
        ],
        '/assets/builder-demos/office-hero.webp' => [
            'file' => 'office-hero.webp',
            'title' => 'Typewriter and pencils',
            'sha256' => '067d035669b66d0b5fccf8f5ce12f1354f5c35171a6ea021fe118028842ef956',
            'cover_sha256' => 'c72e20caf2f808fd8092da187d7c985c48913b3a12d72991a76822b8f878bde1',
            'alternative' => 'An indigo typewriter with cream paper and two red pencils on a writer’s desk.',
        ],
        '/assets/builder-demos/office-detail.webp' => [
            'file' => 'office-detail.webp',
            'title' => 'Reading room',
            'sha256' => 'c49d06c27d011d7e8b7309a4e4998d2bc8094074ca23ca6b29e3f955228a5d7a',
            'cover_sha256' => 'a8d9be5ea8e5c4bb98c83f03caf8c0fa585b9578ff2264c6f4f190ae5eb0a8ec',
            'alternative' => 'Two chairs and a round table with manuscript pages beside a wall of blue bookshelves.',
        ],
        '/assets/builder-demos/residency-hero.webp' => [
            'file' => 'residency-hero.webp',
            'title' => 'Woodland studio',
            'sha256' => '87c5f0b127c96326766e49e1aeaa0527ec13857efe61f98cb19ccd2cdbb2582c',
            'cover_sha256' => '82480f4f932bce9e66c57ade66e0cf7c79832498e8559f2c34f3dbc319fb8ef2',
            'alternative' => 'Rust-red timber cabin with a lit studio window and an open door among tall evergreens.',
        ],
        '/assets/builder-demos/residency-detail.webp' => [
            'file' => 'residency-detail.webp',
            'title' => 'Printmaking table',
            'sha256' => '1ca927c8825a41bd0f68e47b627c83a321989cd6767c9949f2cf1e97a14f5ce5',
            'cover_sha256' => 'eeb786394710ae227bb4697d4deec03d5cd8fb2ec3d0fa0bf81c8462eddb5b4f',
            'alternative' => 'A hand-carved printing block, roller and red and green prints on the workbench by the window.',
        ],
    ];

    private static ?bool $admission = null;

    /** Exact whitelist membership; an ordinary string can still be unknown. */
    /** @return list<string> */
    public static function paths(): array
    {
        return array_keys(self::FILES);
    }

    public static function known(mixed $path): bool
    {
        return is_string($path) && isset(self::FILES[$path]);
    }

    public static function supports(mixed $path): bool
    {
        if (!is_string($path) || !self::known($path)) return false;
        try {
            self::read($path);
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /** Read the exact packaged file through a read-only stream; reject aliases and changed bytes. */
    public static function read(string $path): string
    {
        $filename = self::FILES[$path]['file'] ?? null;
        if ($filename === null) throw new RuntimeException('Library illustration path is not permitted.');
        $bytes = self::readPackaged($filename, self::MAX_BYTES);
        self::assertBytes($path, $bytes);
        return $bytes;
    }

    /** Only an exact, checked library original can select a prebuilt review thumbnail. */
    public static function coverThumbnail(string $digest, string $original): ?string
    {
        foreach (self::FILES as $path => $file) {
            if (!isset($file['cover_sha256']) || $file['sha256'] !== $digest) {
                continue;
            }
            try {
                self::assertBytes($path, $original);
                $bytes = self::readPackaged('cover-' . $file['file'], self::COVER_LIMIT);
                return hash_equals($file['cover_sha256'], hash('sha256', $bytes)) ? $bytes : null;
            } catch (RuntimeException) {
                // A missing or changed decorative preview must never prevent review.
                return null;
            }
        }
        return null;
    }

    /** Only filenames from FILES reach this reader. */
    private static function readPackaged(string $filename, int $limit): string
    {
        $absolute = self::canonicalPath($filename);
        $before = @lstat($absolute);
        if ($before === false || ($before['mode'] & 0170000) !== 0100000
            || $before['size'] < 1 || $before['size'] > $limit) {
            throw new RuntimeException('Library illustration is not a bounded regular file.');
        }
        $stream = @fopen($absolute, 'rb');
        if ($stream === false) throw new RuntimeException('Library illustration cannot be read.');
        try {
            $opened = fstat($stream);
            if ($opened === false || !self::sameFile($before, $opened)) {
                throw new RuntimeException('Library illustration file changed.');
            }
            $bytes = @stream_get_contents($stream, $limit + 1);
            if (!is_string($bytes) || strlen($bytes) !== $before['size']) {
                throw new RuntimeException('Library illustration cannot be read.');
            }

            // Check the path again after opening: a replaced path must not identify a different file.
            if (self::canonicalPath($filename) !== $absolute) throw new RuntimeException('Library illustration path changed.');
            $current = @lstat($absolute);
            $finished = fstat($stream);
            if ($current === false || $finished === false
                || !self::sameFile($before, $current) || !self::sameFile($before, $finished)) {
                throw new RuntimeException('Library illustration file changed.');
            }
            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    /** Pure integrity check, allowing corruption tests without touching packaged assets. */
    public static function assertBytes(string $path, string $bytes): void
    {
        if (!self::known($path)) throw new RuntimeException('Library illustration path is not permitted.');
        $length = strlen($bytes);
        if ($length < 12 || $length > self::MAX_BYTES) throw new RuntimeException('Library illustration size is invalid.');
        if (!hash_equals(self::FILES[$path]['sha256'], hash('sha256', $bytes))) {
            throw new RuntimeException('Library illustration fingerprint does not match.');
        }
        $container = unpack('Vsize', substr($bytes, 4, 4));
        if (substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP'
            || !is_array($container) || ($container['size'] ?? null) !== $length - 8) {
            throw new RuntimeException('Library illustration is not a complete WebP container.');
        }
        $image = @getimagesizefromstring($bytes);
        if (!is_array($image) || $image[2] !== IMAGETYPE_WEBP || $image['mime'] !== 'image/webp'
            || $image[0] < 1 || $image[1] < 1) {
            throw new RuntimeException('Library illustration is not a valid WebP image.');
        }
    }

    /**
     * @return list<array{path:string,title:string,alt:string}>
     * @psalm-api Called by the Builder canvas media PHP partial.
     */
    public static function illustrations(): array
    {
        $choices = [];
        foreach (self::FILES as $path => $file) {
            $choices[] = ['path' => $path, 'title' => $file['title'], 'alt' => $file['alternative']];
        }
        return $choices;
    }

    public static function alternative(string $path): string
    {
        if (!self::known($path)) throw new RuntimeException('Library illustration path is not permitted.');
        return self::FILES[$path]['alternative'];
    }

    /** True only after the ordinary parser admits the exact public library path unchanged. */
    public static function admitted(): bool
    {
        if (self::$admission !== null) return self::$admission;
        self::$admission = false;
        // Stacked is built in: this probe never needs a gallery-source registry lookup.
        $probe = '[{"type":"gallery","heading":"Library media admission check","items":["/assets/builder-demos/studio-hero.webp"],"style":{"layout":"stacked","tone":"light","spacing":"normal"}}]';
        try {
            $parsed = BuilderBlockStack::parse($probe, [], 'https://platform.example.test');
            self::$admission = ($parsed[0]['type'] ?? null) === 'gallery'
                && ($parsed[0]['items'] ?? null) === ['/assets/builder-demos/studio-hero.webp']
                && ($parsed[0]['style']['layout'] ?? null) === 'stacked';
        } catch (BuilderPageValidationException) {
            self::$admission = false;
        }
        return self::$admission;
    }

    /**
     * @param array<array-key,int> $first
     * @param array<array-key,int> $second
     */
    private static function sameFile(array $first, array $second): bool
    {
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
            if (!isset($first[$field], $second[$field]) || $first[$field] !== $second[$field]) {
                return false;
            }
        }
        return true;
    }

    private static function canonicalPath(string $filename): string
    {
        $public = dirname(__DIR__, 2) . '/public';
        $absolute = $public . '/assets/builder-demos/' . $filename;
        foreach ([$public, $public . '/assets', $public . '/assets/builder-demos', $absolute] as $component) {
            clearstatcache(true, $component);
            if (is_link($component)) throw new RuntimeException('Library illustration cannot use a symbolic link.');
        }
        if (realpath($absolute) !== $absolute || !is_file($absolute)) {
            throw new RuntimeException('Library illustration is missing or noncanonical.');
        }
        return $absolute;
    }
}
