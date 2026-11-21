<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Photo;

use Nebula\Reviews\Model\Photo\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    use ImageFixture;

    private const MB = 1048576;

    public function testAcceptsJpegPngAndWebp(): void
    {
        $files = [
            $this->upload($this->image('jpeg', 400, 300)),
            $this->upload($this->image('png', 300, 400)),
            $this->upload($this->image('webp', 200, 200)),
        ];

        self::assertSame([], $this->validator()->validate($files, 3, 5 * self::MB));
    }

    public function testRefusesMoreFilesThanAllowed(): void
    {
        $file = $this->upload($this->image('jpeg', 300, 300));

        $errors = $this->validator()->validate([$file, $file], 1, 5 * self::MB);

        self::assertSame(['You can add up to 1 photos.'], $this->texts($errors));
    }

    public function testJudgesTheContentNotTheName(): void
    {
        $fake = $this->upload($this->file('<?php echo 1;'), 'holiday.jpg');

        $errors = $this->validator()->validate([$fake], 3, 5 * self::MB);

        self::assertSame(['holiday.jpg is not a JPEG, PNG or WebP photo.'], $this->texts($errors));
    }

    public function testRefusesGif(): void
    {
        $image = imagecreatetruecolor(300, 300);
        $path = $this->tempFile();
        imagegif($image, $path);

        $errors = $this->validator()->validate([$this->upload($path, 'a.gif')], 3, 5 * self::MB);

        self::assertSame(['a.gif is not a JPEG, PNG or WebP photo.'], $this->texts($errors));
    }

    public function testRefusesFileOverTheSizeLimit(): void
    {
        $file = $this->upload($this->image('png', 300, 300), 'big.png');

        $errors = $this->validator()->validate([$file], 3, 10);

        self::assertSame(['big.png is larger than 0 MB.'], $this->texts($errors));
    }

    public function testPhpSizeLimitReadsAsTooBig(): void
    {
        $file = ['name' => 'big.jpg', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_INI_SIZE];

        $errors = $this->validator()->validate([$file], 3, 5 * self::MB);

        self::assertSame(['big.jpg is larger than 5 MB.'], $this->texts($errors));
    }

    public function testRefusesFileThatWasNotUploaded(): void
    {
        $file = $this->upload($this->image('jpeg', 300, 300), 'a.jpg');

        $errors = $this->validator(false)->validate([$file], 3, 5 * self::MB);

        self::assertSame(['a.jpg could not be uploaded. Please try again.'], $this->texts($errors));
    }

    public function testRefusesTooSmallPhoto(): void
    {
        $file = $this->upload($this->image('jpeg', 600, 199), 'thin.jpg');

        $errors = $this->validator()->validate([$file], 3, 5 * self::MB);

        self::assertSame(['thin.jpg is too small. Photos need at least 200 pixels on each side.'], $this->texts($errors));
    }

    public function testNameIsCutToItsBaseName(): void
    {
        $fake = $this->upload($this->file('nope'), 'C:\\Users\\me\\x.jpg');

        $errors = $this->validator()->validate([$fake], 3, 5 * self::MB);

        self::assertSame(['x.jpg is not a JPEG, PNG or WebP photo.'], $this->texts($errors));
    }

    public function testOneMessagePerBadFile(): void
    {
        $good = $this->upload($this->image('jpeg', 300, 300));
        $bad = $this->upload($this->file('nope'), 'b.jpg');

        $errors = $this->validator()->validate([$good, $bad, $bad], 3, 5 * self::MB);

        self::assertCount(2, $errors);
    }

    /**
     * @param bool $uploaded
     * @return Validator
     */
    private function validator(bool $uploaded = true): Validator
    {
        return new class ($uploaded) extends Validator {
            /**
             * @param bool $uploaded
             */
            public function __construct(private readonly bool $uploaded)
            {
            }

            /**
             * @param string $path
             * @return bool
             */
            protected function isUploaded(string $path): bool
            {
                return $this->uploaded;
            }
        };
    }

    /**
     * @param string $path
     * @param string $name
     * @return array{name: string, tmp_name: string, size: int, error: int}
     */
    private function upload(string $path, string $name = 'photo.jpg'): array
    {
        return ['name' => $name, 'tmp_name' => $path, 'size' => (int) filesize($path), 'error' => UPLOAD_ERR_OK];
    }

    /**
     * @param list<\Magento\Framework\Phrase> $errors
     * @return list<string>
     */
    private function texts(array $errors): array
    {
        return array_map(static fn ($phrase): string => (string) $phrase, $errors);
    }
}
