<?php
/**
 * The newsletter administration in admin4: a submit control posts the same fields whichever element draws it. The test
 * records, per template, every control that submits a form (name, value expression, form, disabled, data-* names, in
 * source order) and compares the current templates with that record, ignoring the element (<input> or <button>).
 * Reads files only, without a kernel or a database:
 *
 *   php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAdmin4SubmitFieldsTest.php
 *
 * Re-record the fixture only for a deliberate change of a form field: the failure of testFixtureIsComplete prints the
 * JSON of the current templates.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

use PHPUnit\Framework\TestCase;

class cjwNewsletterAdmin4SubmitFieldsTest extends TestCase
{
    const FIXTURE = 'tests/fixtures/admin4-submit-fields.json';

    private static function root(): string
    {
        return dirname( __DIR__ );
    }

    /**
     * Index of the ">" that ends the tag starting at $from, skipping quoted values and {...} template expressions
     * (both may contain ">" and quotes), or the length of the source for a tag that never ends.
     */
    private static function tagEnd( string $s, int $from ): int
    {
        $depth = 0;
        $quote = '';
        $n = strlen( $s );
        for ( $i = $from; $i < $n; $i++ )
        {
            $c = $s[$i];
            if ( $c === '{' )
                $depth++;
            elseif ( $c === '}' && $depth > 0 )
                $depth--;
            elseif ( $depth === 0 )
            {
                if ( $quote !== '' )
                {
                    if ( $c === $quote )
                        $quote = '';
                }
                elseif ( $c === '"' || $c === "'" )
                    $quote = $c;
                elseif ( $c === '>' )
                    return $i;
            }
        }
        return $n;
    }

    /**
     * @return array attribute name (lower case) => raw value (null for an attribute without a value); template
     *               expressions between attributes are skipped
     */
    private static function attributes( string $body ): array
    {
        $out = array();
        $n = strlen( $body );
        $i = 0;
        while ( $i < $n )
        {
            $c = $body[$i];
            if ( ctype_space( $c ) || $c === '/' )
            {
                $i++;
                continue;
            }
            if ( $c === '{' )
            {
                $depth = 0;
                for ( ; $i < $n; $i++ )
                {
                    if ( $body[$i] === '{' )
                        $depth++;
                    elseif ( $body[$i] === '}' && --$depth === 0 )
                    {
                        $i++;
                        break;
                    }
                }
                continue;
            }
            $start = $i;
            while ( $i < $n && !ctype_space( $body[$i] ) && $body[$i] !== '=' && $body[$i] !== '/' && $body[$i] !== '{' )
                $i++;
            $name = strtolower( substr( $body, $start, $i - $start ) );
            while ( $i < $n && ctype_space( $body[$i] ) )
                $i++;
            if ( $i >= $n || $body[$i] !== '=' )
            {
                if ( $name !== '' )
                    $out[$name] = null;
                continue;
            }
            $i++;
            while ( $i < $n && ctype_space( $body[$i] ) )
                $i++;
            $value = '';
            if ( $i < $n && ( $body[$i] === '"' || $body[$i] === "'" ) )
            {
                $quote = $body[$i++];
                $depth = 0;
                $vs = $i;
                for ( ; $i < $n; $i++ )
                {
                    if ( $body[$i] === '{' )
                        $depth++;
                    elseif ( $body[$i] === '}' && $depth > 0 )
                        $depth--;
                    elseif ( $depth === 0 && $body[$i] === $quote )
                        break;
                }
                $value = substr( $body, $vs, $i - $vs );
                $i++;
            }
            else
            {
                $vs = $i;
                while ( $i < $n && !ctype_space( $body[$i] ) )
                    $i++;
                $value = substr( $body, $vs, $i - $vs );
            }
            $out[$name] = $value;
        }
        return $out;
    }

    /**
     * The controls of one template, read the way the form sees them.
     *
     * @return array 'submits' => controls that submit (input type submit or image, input with an a4-btn class and no
     *               type, button with no type or type submit), 'buttons' => controls of type button, both in source
     *               order; a control is array( tag, type, name, value, form, disabled, data )
     */
    public static function controls( string $source ): array
    {
        $source = (string)preg_replace( '/\{\*.*?\*\}/s', '', $source );
        $out = array( 'submits' => array(), 'buttons' => array() );
        if ( !preg_match_all( '/<(input|button)(?=[\s\/>])/i', $source, $m, PREG_OFFSET_CAPTURE ) )
            return $out;
        $resume = 0;
        foreach ( $m[1] as $k => $hit )
        {
            $at = $m[0][$k][1];
            if ( $at < $resume )
                continue;
            $tag = strtolower( $hit[0] );
            $end = self::tagEnd( $source, $at + strlen( $tag ) + 1 );
            $resume = $end;
            $attrs = self::attributes( substr( $source, $at + strlen( $tag ) + 1, $end - $at - strlen( $tag ) - 1 ) );
            $type = isset( $attrs['type'] ) ? strtolower( (string)$attrs['type'] ) : null;
            $class = (string)( $attrs['class'] ?? '' );
            if ( $tag === 'input' )
            {
                if ( $type === null && !preg_match( '/(?<![\w\-])a4-btn(?![\w\-])/', $class ) )
                    continue;
                $effective = $type ?? 'submit';
                if ( !in_array( $effective, array( 'submit', 'image', 'button' ), true ) )
                    continue;
            }
            else
            {
                $effective = $type ?? 'submit';
                if ( !in_array( $effective, array( 'submit', 'button' ), true ) )
                    continue;
            }
            $data = array();
            foreach ( array_keys( $attrs ) as $name )
                if ( strncmp( $name, 'data-', 5 ) === 0 )
                    $data[] = $name;
            $control = array(
                'tag' => $tag,
                'type' => $effective,
                'name' => $attrs['name'] ?? null,
                'value' => $attrs['value'] ?? null,
                'form' => $attrs['form'] ?? null,
                'disabled' => array_key_exists( 'disabled', $attrs ),
                'data' => $data,
            );
            $out[$effective === 'button' ? 'buttons' : 'submits'][] = $control;
        }
        return $out;
    }

    /** the controls without the element, which is the one thing a conversion changes */
    private static function comparable( array $controls ): array
    {
        foreach ( $controls as $kind => $list )
            foreach ( $list as $i => $control )
            {
                unset( $control['tag'] );
                $controls[$kind][$i] = $control;
            }
        return $controls;
    }

    /**
     * @return array path below design/admin4 => controls, for every template that has any, sorted by path
     */
    private static function current(): array
    {
        $out = array();
        $base = self::root() . '/design/admin4';
        $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );
        foreach ( $it as $file )
        {
            if ( substr( (string)$file, -4 ) !== '.tpl' )
                continue;
            $controls = self::controls( (string)file_get_contents( (string)$file ) );
            if ( $controls['submits'] || $controls['buttons'] )
                $out[substr( (string)$file, strlen( $base ) + 1 )] = $controls;
        }
        ksort( $out );
        return $out;
    }

    private static function fixture(): array
    {
        $file = self::root() . '/' . self::FIXTURE;
        if ( !is_file( $file ) )
            return array();
        $data = json_decode( (string)file_get_contents( $file ), true );
        return is_array( $data ) ? $data : array();
    }

    public function testControlsAreReadAsTheFormSeesThem()
    {
        $input = '<input class="a4-btn" type="submit" name="EditButton" value="{\'Edit\'|i18n( \'x\' )|wash}" form="f1" data-cb-confirm="{\'Sure > ?\'|i18n( \'x\',, hash( \'%t\', "a>b" ) )}" />';
        $button = '<button class="a4-btn" type="submit" name="EditButton" value="{\'Edit\'|i18n( \'x\' )|wash}" form="f1" data-cb-confirm="{\'Sure > ?\'|i18n( \'x\',, hash( \'%t\', "a>b" ) )}"><i></i></button>';
        $read = self::controls( $input );
        $this->assertCount( 1, $read['submits'] );
        $this->assertSame( 'EditButton', $read['submits'][0]['name'] );
        $this->assertSame( '{\'Edit\'|i18n( \'x\' )|wash}', $read['submits'][0]['value'] );
        $this->assertSame( 'f1', $read['submits'][0]['form'] );
        $this->assertSame( array( 'data-cb-confirm' ), $read['submits'][0]['data'] );
        $this->assertSame( self::comparable( $read ), self::comparable( self::controls( $button ) ), 'input to button changes nothing' );

        $this->assertNotSame( self::comparable( $read ), self::comparable( self::controls( str_replace( ' value="{\'Edit\'|i18n( \'x\' )|wash}"', '', $button ) ) ), 'a dropped value' );
        $this->assertNotSame( self::comparable( $read ), self::comparable( self::controls( str_replace( ' form="f1"', '', $button ) ) ), 'a dropped form' );
        $this->assertNotSame( self::comparable( $read ), self::comparable( self::controls( str_replace( '<button ', '<button disabled="disabled" ', $button ) ) ), 'a changed disabled' );

        $two = '<input class="a4-btn" type="submit" name="A" value="a" /><input class="a4-btn" type="submit" name="B" value="b" />';
        $swapped = '<input class="a4-btn" type="submit" name="B" value="b" /><input class="a4-btn" type="submit" name="A" value="a" />';
        $this->assertNotSame( self::comparable( self::controls( $two ) ), self::comparable( self::controls( $swapped ) ), 'swapped order' );

        $mixed = self::controls( '{* <input type="submit" name="Gone" /> *}<input class="a4-btn" type="button" name="Plain" value="p" /><input class="a4-btn" name="Default" value="d" /><input type="text" name="T" /><input type="checkbox" name="C" /><button name="B">x</button><button type="button" name="Q">y</button>' );
        $this->assertSame( array( 'Default', 'B' ), array_column( $mixed['submits'], 'name' ), 'default-type controls submit' );
        $this->assertSame( array( 'Plain', 'Q' ), array_column( $mixed['buttons'], 'name' ), 'type="button" is recorded separately' );
    }

    public function testFixtureIsComplete()
    {
        $current = self::current();
        $this->assertGreaterThan( 20, count( $current ) );
        $missing = array_diff( array_keys( $current ), array_keys( self::fixture() ) );
        $this->assertSame( array(), array_values( $missing ), 'Templates missing from ' . self::FIXTURE . '; record it with this JSON:' . "\n" .
            json_encode( $current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
    }

    public function testFormsPostTheSameFields()
    {
        $fixture = self::fixture();
        $this->assertNotEmpty( $fixture );
        foreach ( $fixture as $path => $recorded )
        {
            $file = self::root() . '/design/admin4/' . $path;
            $this->assertFileExists( $file, $path );
            $this->assertSame( self::comparable( $recorded ), self::comparable( self::controls( (string)file_get_contents( $file ) ) ), $path );
        }
    }
}
