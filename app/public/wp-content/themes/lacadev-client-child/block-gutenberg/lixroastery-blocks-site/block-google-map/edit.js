import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
} from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useInserterPreview, BlockPreviewMock } from '../../utils/preview';
import {
	ResponsiveSelectControl,
	ResponsiveRangeControl,
	ContainerModeControl,
	getBlockLayoutClass,
} from '../../utils/inspector-panels';
import {
	FontSizeControls,
	HeadingTagControl,
	getFontSizeVars,
} from '../../utils/typography';

const MARGIN_MAP = {
	left: '0 auto 0 0',
	center: '0 auto',
	right: '0 0 0 auto',
};

const MAX_WIDTH_KEYS = {
	pc: 'maxWidth',
	tablet: 'maxWidthTablet',
	mobile: 'maxWidthMobile',
};
const HEIGHT_KEYS = {
	pc: 'height',
	tablet: 'heightTablet',
	mobile: 'heightMobile',
};
const CONTENT_ALIGN_KEYS = {
	pc: 'contentAlign',
	tablet: 'contentAlignTablet',
	mobile: 'contentAlignMobile',
};

const FONT_SIZE_FIELDS = [
	{
		name: 'gmap-title',
		attr: 'titleFontSize',
		label: __( 'Tiêu đề', 'laca' ),
		max: 80,
	},
	{
		name: 'gmap-link',
		attr: 'linkFontSize',
		label: __( 'Chữ của link', 'laca' ),
		max: 40,
	},
];

// Giữ đúng logic với render.php: chỉ nhận link nhúng của Google Maps, còn lại
// coi là địa chỉ/toạ độ.
const EMBED_PREFIX = 'https://www.google.com/maps/embed';

function buildEmbedUrl( location, zoom ) {
	const value = ( location || '' ).trim();
	if ( ! value ) {
		return '';
	}
	if ( value.startsWith( EMBED_PREFIX ) ) {
		return value;
	}
	return `https://www.google.com/maps?q=${ encodeURIComponent(
		value
	) }&z=${ zoom }&output=embed`;
}

export default function Edit( { attributes, setAttributes } ) {
	const isPreview = useInserterPreview( attributes );
	const layoutClass = getBlockLayoutClass( attributes.containerMode );
	const blockProps = useBlockProps( {
		className: [ 'container-fluid', layoutClass ]
			.filter( Boolean )
			.join( ' ' ),
		style: getFontSizeVars( attributes, FONT_SIZE_FIELDS ),
	} );

	if ( isPreview ) {
		return (
			<BlockPreviewMock
				kicker={ __( 'Google Map', 'laca' ) }
				title={ __( 'Bản đồ vị trí', 'laca' ) }
				columns={ 1 }
			/>
		);
	}

	const {
		containerMode = 'inherit',
		maxWidth,
		maxWidthTablet,
		maxWidthMobile,
		height,
		heightTablet,
		heightMobile,
		contentAlign,
		contentAlignTablet,
		contentAlignMobile,
		location,
		zoom,
		mapLink,
		title,
		linkText,
		titleTag = 'p',
	} = attributes;

	const embedUrl = buildEmbedUrl( location, zoom );
	const isEmbedUrl = ( location || '' ).trim().startsWith( EMBED_PREFIX );

	const maxWidthStyle = {
		'--mw-pc': `${ maxWidth }%`,
		'--mw-tablet': `${ maxWidthTablet }%`,
		'--mw-mobile': `${ maxWidthMobile }%`,
		'--align-margin-pc': MARGIN_MAP[ contentAlign ] || MARGIN_MAP.center,
		'--align-margin-tablet':
			MARGIN_MAP[ contentAlignTablet ] || MARGIN_MAP.center,
		'--align-margin-mobile':
			MARGIN_MAP[ contentAlignMobile ] || MARGIN_MAP.center,
	};

	const frameStyle = {
		'--map-h-pc': `${ height }px`,
		'--map-h-tablet': `${ heightTablet }px`,
		'--map-h-mobile': `${ heightMobile }px`,
	};

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Bố cục', 'laca' ) }
					initialOpen={ true }
				>
					<ContainerModeControl
						value={ containerMode }
						onChange={ ( v ) =>
							setAttributes( { containerMode: v } )
						}
					/>
					<ResponsiveRangeControl
						label={ __( 'Kích thước tối đa (%)', 'laca' ) }
						min={ 10 }
						max={ 100 }
						valuesByDevice={ {
							pc: maxWidth,
							tablet: maxWidthTablet,
							mobile: maxWidthMobile,
						} }
						onChange={ ( device, v ) =>
							setAttributes( { [ MAX_WIDTH_KEYS[ device ] ]: v } )
						}
					/>
					<ResponsiveRangeControl
						label={ __( 'Chiều cao khung bản đồ (px)', 'laca' ) }
						min={ 200 }
						max={ 1000 }
						step={ 10 }
						valuesByDevice={ {
							pc: height,
							tablet: heightTablet,
							mobile: heightMobile,
						} }
						onChange={ ( device, v ) =>
							setAttributes( { [ HEIGHT_KEYS[ device ] ]: v } )
						}
					/>
				</PanelBody>

				<PanelBody
					title={ __( 'Căn lề', 'laca' ) }
					initialOpen={ true }
				>
					<ResponsiveSelectControl
						label={ __( 'Vị trí khung', 'laca' ) }
						options={ [
							{ label: __( 'Trái', 'laca' ), value: 'left' },
							{ label: __( 'Giữa', 'laca' ), value: 'center' },
							{ label: __( 'Phải', 'laca' ), value: 'right' },
						] }
						valuesByDevice={ {
							pc: contentAlign,
							tablet: contentAlignTablet,
							mobile: contentAlignMobile,
						} }
						onChange={ ( device, v ) =>
							setAttributes( {
								[ CONTENT_ALIGN_KEYS[ device ] ]: v,
							} )
						}
					/>
				</PanelBody>

				<PanelBody
					title={ __( 'Bản đồ', 'laca' ) }
					initialOpen={ true }
				>
					<TextareaControl
						label={ __( 'Địa chỉ hoặc link nhúng', 'laca' ) }
						help={ __(
							'Nhập địa chỉ, tên địa điểm hoặc toạ độ (vd: 3.4372, -76.5225). Hoặc dán link nhúng từ Google Maps → Chia sẻ → Nhúng bản đồ (phần trong src="…", bắt đầu bằng https://www.google.com/maps/embed).',
							'laca'
						) }
						value={ location }
						rows={ 3 }
						onChange={ ( v ) => setAttributes( { location: v } ) }
					/>
					{ ! isEmbedUrl && (
						<RangeControl
							label={ __( 'Mức phóng to', 'laca' ) }
							value={ zoom }
							min={ 1 }
							max={ 21 }
							onChange={ ( v ) => setAttributes( { zoom: v } ) }
						/>
					) }
					<TextControl
						label={ __( 'Link mở Google Maps', 'laca' ) }
						help={ __(
							'Để trống sẽ tự tạo link tìm kiếm theo địa chỉ ở trên.',
							'laca'
						) }
						type="url"
						value={ mapLink }
						onChange={ ( v ) => setAttributes( { mapLink: v } ) }
					/>
				</PanelBody>

				<PanelBody
					title={ __( 'Kiểu chữ', 'laca' ) }
					initialOpen={ false }
				>
					<HeadingTagControl
						label={ __( 'Thẻ tiêu đề', 'laca' ) }
						value={ titleTag }
						onChange={ ( v ) => setAttributes( { titleTag: v } ) }
					/>
					<FontSizeControls
						attributes={ attributes }
						setAttributes={ setAttributes }
						fields={ FONT_SIZE_FIELDS }
					/>
				</PanelBody>
			</InspectorControls>

			<section { ...blockProps }>
				<div
					className="block-google-map__maxwidth"
					style={ maxWidthStyle }
				>
					<figure
						className="block-google-map__frame"
						style={ frameStyle }
					>
						{ embedUrl ? (
							<iframe
								className="block-google-map__iframe block-google-map__iframe--editor"
								src={ embedUrl }
								title={ __( 'Bản đồ Google Maps', 'laca' ) }
								loading="lazy"
							/>
						) : (
							<div className="block-google-map__placeholder">
								{ __(
									'Nhập địa chỉ ở panel "Bản đồ" bên phải để hiển thị bản đồ.',
									'laca'
								) }
							</div>
						) }
						<figcaption className="block-google-map__caption">
							<RichText
								tagName={ titleTag }
								className="block-google-map__title"
								value={ title }
								allowedFormats={ [] }
								placeholder={ __( 'Tiêu đề…', 'laca' ) }
								onChange={ ( v ) =>
									setAttributes( { title: v } )
								}
							/>
							<RichText
								tagName="span"
								className="block-google-map__link"
								value={ linkText }
								allowedFormats={ [] }
								placeholder={ __( 'Chữ của link…', 'laca' ) }
								onChange={ ( v ) =>
									setAttributes( { linkText: v } )
								}
							/>
						</figcaption>
					</figure>
				</div>
			</section>
		</>
	);
}
