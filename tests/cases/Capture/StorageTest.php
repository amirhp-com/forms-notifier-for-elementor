<?php
/**
 * Storage folder: location, encryption, archives, sending, Site Health, uninstall.
 *
 * @package FormsNotifier
 */

// phpcs:disable

namespace AmirhpCom\FormsNotifier\Tests\Capture;

use AmirhpCom\FormsNotifier\Attachments\ArchiveGuard;
use AmirhpCom\FormsNotifier\Attachments\PathGuard;
use AmirhpCom\FormsNotifier\Attachments\Storage;
use AmirhpCom\FormsNotifier\Core\Installer;
use AmirhpCom\FormsNotifier\Core\Settings;
use AmirhpCom\FormsNotifier\Delivery\Worker;
use AmirhpCom\FormsNotifier\Health\SiteHealth;
use AmirhpCom\FormsNotifier\Model\Attachment;
use AmirhpCom\FormsNotifier\Model\Message;
use AmirhpCom\FormsNotifier\Model\Recipient;
use AmirhpCom\FormsNotifier\Model\SendResult;
use AmirhpCom\FormsNotifier\Tests\Db;
use AmirhpCom\FormsNotifier\Tests\FakeChannel;
use AmirhpCom\FormsNotifier\Tests\Fixtures;
use AmirhpCom\FormsNotifier\Tests\HttpMock;
use AmirhpCom\FormsNotifier\Tests\TestCase;

final class StorageTest extends TestCase {

	public function setUp(): void {
		Db::reset();
	}

	private function clear( Attachment $file ): ?string {
		$out  = fopen( 'php://temp', 'w+b' );
		$done = Storage::stream( $file, $out );
		rewind( $out );
		return $done ? (string) stream_get_contents( $out ) : null;
	}

	private function zip( array $files, string $name = 'a.zip' ): Attachment {
		$path = Db::uploads() . '/' . uniqid( 'z', true ) . '-' . $name;
		$zip  = new \ZipArchive();
		$zip->open( $path, \ZipArchive::CREATE );
		foreach ( $files as $inner => $content ) {
			$zip->addFromString( $inner, $content );
		}
		$zip->close();
		$file = Fixtures::file( $name, (string) file_get_contents( $path ) );
		unlink( $path );
		return $file;
	}

	public function test_location_cannot_be_changed(): void {
		$this->filter( 'fnfe_files_dir', static function () {
			return '/srv/other';
		} );
		$this->assertSame( wp_normalize_path( Db::uploads() ) . '/fnfe-files', Storage::base() );
		$this->assertSame( Storage::base() . '/', Storage::dir() );
	}

	public function test_index_in_every_folder(): void {
		$this->freeze( gmmktime( 10, 0, 0, 3, 5, 2026 ) );
		$copy = Storage::keep( Fixtures::file() );
		$this->assertNotNull( $copy );
		$this->assertTrue( is_file( Storage::base() . '/index.php' ) );
		$this->assertTrue( is_file( Storage::base() . '/2026/index.php' ), 'year folder' );
		$this->assertTrue( is_file( Storage::base() . '/2026/03/index.php' ), 'month folder' );
	}

	public function test_copies_are_encrypted(): void {
		foreach ( [ '', 'x', 'secret words', random_bytes( 65536 ), random_bytes( 65537 ), str_repeat( 'secret words', 40000 ) ] as $content ) {
			$copy = Storage::keep( Fixtures::file( 'cv.pdf', $content ) );
			$this->assertNotNull( $copy );
			$this->assertSame( strlen( $content ), $copy->size, 'size of the clear file' );
			$this->assertSame( 'pdf', $copy->ext );
			$disk = (string) file_get_contents( $copy->path );
			$this->assertNotContains( 'secret words', $disk );
			$this->assertSame( 'FNFEBOX1', substr( $disk, 0, 8 ) );
			$this->assertTrue( $this->clear( $copy ) === $content );
		}
	}

	public function test_changed_or_cut_copies_are_refused(): void {
		$copy = Storage::keep( Fixtures::file( 'cv.pdf', str_repeat( 'a', 70000 ) ) );
		$disk = (string) file_get_contents( $copy->path );
		file_put_contents( $copy->path, substr( $disk, 0, 65600 ) );
		$this->assertNull( $this->clear( $copy ), 'cut' );
		$disk[100] = $disk[100] === 'a' ? 'b' : 'a';
		file_put_contents( $copy->path, $disk );
		$this->assertNull( $this->clear( $copy ), 'changed' );
		$this->assertNull( Storage::open( $copy ) );
	}

	public function test_copies_of_the_first_version_can_be_read(): void {
		$copy = Storage::keep( Fixtures::file() );
		file_put_contents( $copy->path, 'clear text' );
		$this->assertSame( 'clear text', $this->clear( $copy ) );
	}

	public function test_only_files_of_the_folder_are_opened(): void {
		$file         = Fixtures::file();
		$file->stored = true;
		$this->assertNull( Storage::open( $file ) );
		$this->assertNull( $this->clear( $file ) );
	}

	public function test_channels_get_a_clear_copy_that_is_removed(): void {
		$copy = Storage::keep( Fixtures::file( 'cv.pdf', 'clear words' ) );
		$m    = new Message( 'fake', new Recipient( 'fake', 'desk' ) );
		$m->attachments = [ $copy ];
		$seen = [];
		FakeChannel::install();
		FakeChannel::$results = [ static function ( Message $message ) use ( &$seen ) {
			$file = $message->attachments[0];
			$seen = [ $file->path, file_get_contents( $file->path ), PathGuard::is_safe( $file->path ), $file->name ];
			return SendResult::success( 'fake' );
		} ];
		$this->assertTrue( Worker::deliver( $m )->ok );
		$this->assertSame( 'clear words', $seen[1] );
		$this->assertTrue( $seen[2], 'allowed while it is open' );
		$this->assertSame( 'cv.pdf', $seen[3] );
		$this->assertFalse( file_exists( $seen[0] ), 'removed after sending' );
		$this->assertSame( $copy->path, $m->attachments[0]->path, 'the message keeps the stored path' );
		$this->assertTrue( file_exists( $copy->path ) );
	}

	public function test_archives(): void {
		$this->assertNotNull( Storage::keep( $this->zip( [ 'photo.jpg' => 'x', 'docs/plan.pdf' => 'x' ] ) ) );
		$this->assertNotNull( Storage::keep( $this->zip( [ 'word/document.xml' => '<x/>', '_rels/.rels' => '<x/>' ], 'letter.docx' ) ) );
		foreach ( [ 'shell.php', 'a/b/x.phtml', 'x.php.jpg', 'run.sh', 'inner.zip', 'inner.tar.gz', '.htaccess' ] as $name ) {
			$this->assertNull( Storage::keep( $this->zip( [ 'photo.jpg' => 'x', $name => 'x' ] ) ), $name );
			$this->assertNull( Storage::keep( $this->zip( [ $name => 'x' ], 'letter.docx' ) ), 'docx ' . $name );
		}
		$this->assertNull( Storage::keep( Fixtures::file( 'broken.zip', 'PK not a zip' ) ) );
		$this->assertNull( Storage::keep( Fixtures::file( 'a.rar', 'x' ) ) );
		$this->assertNull( Storage::keep( Fixtures::file( 'a.pdf', "Rar!\x1A\x07\x00" ) ), 'content counts, not the name' );
		$this->assertNull( Storage::keep( Fixtures::file( 'a.pdf', (string) gzencode( 'x' ) ) ) );
		$this->assertTrue( ArchiveGuard::is_clean( Fixtures::file()->path, 'pdf' ) );
	}

	public function test_site_health(): void {
		Settings::set( 'attachments.keep_copy', true );
		$check = SiteHealth::check( 'storage' );
		$this->assertSame( 'good', $check['status'] );
		$this->assertContains( 'encrypted', $check['message'] );
		HttpMock::assertNoRequests();
	}

	public function test_uninstall(): void {
		$copy = Storage::keep( Fixtures::file() );
		$this->assertNotSame( false, get_option( Storage::KEY_OPTION ) );
		Settings::set( 'privacy.delete_on_uninstall', true );
		Installer::uninstall_site();
		$this->assertFalse( file_exists( $copy->path ) );
		$this->assertFalse( is_dir( Storage::base() ) );
		$this->assertFalse( get_option( Storage::KEY_OPTION ) );
		\AmirhpCom\FormsNotifier\Core\DbSchema::install();
	}
}
